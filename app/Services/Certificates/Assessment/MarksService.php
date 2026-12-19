<?php

namespace App\Services\Certificates\Assessment;

use App\Exceptions\RuleViolation;
use App\Models\Academic\AssessmentComponent;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\EnrollmentMark;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Certificates\CertificateSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Reads and writes enrollment_marks of one course run. One row per (course run, component); max_marks is a snapshot. */
final class MarksService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return Collection<int, AssessmentComponent> */
    public function components()
    {
        return AssessmentComponent::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get();
    }

    /**
     * Everything the entry sheet needs: the components (with the saved marks, or the component default max) and the live result.
     *
     * @return array<string, mixed>
     */
    public function sheet(EnrollmentItem $item): array
    {
        $item->loadMissing(['enrollment.student', 'enrollment.program', 'course', 'marks']);
        $marks = $item->marks->keyBy('component_id');
        $components = $this->components();

        // a component that was deactivated but still carries marks stays visible so nothing is silently dropped
        $extra = $marks->keys()->diff($components->pluck('id'));
        if ($extra->isNotEmpty()) {
            $components = $components->concat(AssessmentComponent::query()->whereIn('id', $extra)->get());
        }

        $settings = new CertificateSettings;
        $calc = new ResultCalculator($settings);
        $result = $calc->course($item);

        return [
            'item' => [
                'id' => $item->id,
                'enrollment_id' => $item->enrollment_id,
                'student' => $item->enrollment->student->full_name,
                'admission_no' => $item->enrollment->student->admission_no,
                'course' => $item->course->name,
                'program' => $item->enrollment->program->name,
                'status' => $item->status->value,
                'locked' => AccessLock::locked($item),
            ],
            'components' => $components->map(fn (AssessmentComponent $c) => [
                'id' => $c->id,
                'code' => $c->code->value,
                'name' => $c->name,
                'name_ur' => $c->name_ur,
                'default_max' => (float) $c->max_marks,
                'obtained' => isset($marks[$c->id]) ? (float) $marks[$c->id]->obtained : null,
                'max' => isset($marks[$c->id]) ? (float) $marks[$c->id]->max_marks : (float) $c->max_marks,
                'remarks' => $marks[$c->id]->remarks ?? null,
                'pass_percent' => $settings->componentPassPercent($c->id),
            ])->values()->all(),
            'result' => $result,
            'mode' => $settings->gradingMode($item->enrollment->program_id),
            'pass_percent' => $settings->coursePassPercent($item->course_id),
            'bands' => $settings->gradeBands(),
            'fail_grade' => $settings->failGrade(),
            'attempts' => $this->attempts($item),
            'can_retake' => $result !== null && ! $result['passed'] && ! AccessLock::locked($item),
        ];
    }

    /** Earlier attempts of this course run (oldest first). @return list<array{attempt_no: int, percent: ?float, grade: ?string, passed: bool, note: ?string, at: string}> */
    public function attempts(EnrollmentItem $item): array
    {
        return DB::table('enrollment_attempts')->where('company_id', $item->company_id)->where('enrollment_item_id', $item->id)->orderBy('attempt_no')
            ->get(['attempt_no', 'percent', 'grade', 'passed', 'note', 'created_at'])
            ->map(fn ($a) => ['attempt_no' => (int) $a->attempt_no, 'percent' => $a->percent === null ? null : (float) $a->percent, 'grade' => $a->grade, 'passed' => (bool) $a->passed, 'note' => $a->note, 'at' => substr((string) $a->created_at, 0, 10)])->all();
    }

    /**
     * Retake: the current (failed) result is archived as an attempt and the marks are cleared so the next attempt is entered fresh.
     *
     * @return array{attempt_no: int}
     */
    public function retake(EnrollmentItem $item, User $by, ?string $note = null): array
    {
        if (AccessLock::locked($item)) {
            throw new RuleViolation('marks_locked', __('A certificate has already been issued for this enrolment. Revoke it before changing marks.'));
        }

        return DB::transaction(function () use ($item, $by, $note) {
            $item = EnrollmentItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $item->load(['marks', 'course', 'enrollment']);
            $r = (new ResultCalculator(new CertificateSettings))->course($item);

            if ($r === null) {
                throw new RuleViolation('retake_no_result', __('There is no result to retake yet.'));
            }

            if ($r['passed']) {
                throw new RuleViolation('retake_passed', __('This course was passed: only a failed result can be retaken.'));
            }

            $no = ((int) DB::table('enrollment_attempts')->where('enrollment_item_id', $item->id)->max('attempt_no')) + 1;
            DB::table('enrollment_attempts')->insert([
                'id' => (string) Str::uuid7(), 'company_id' => $item->company_id, 'enrollment_item_id' => $item->id, 'attempt_no' => $no,
                'obtained' => $r['obtained'], 'max_marks' => $r['max'], 'percent' => $r['percent'], 'grade' => $r['grade'], 'passed' => false,
                'marks' => json_encode($item->marks->map(fn ($m) => ['component_id' => $m->component_id, 'obtained' => (float) $m->obtained, 'max' => (float) $m->max_marks, 'remarks' => $m->remarks])->values()->all()),
                'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null, 'recorded_by' => $by->id, 'created_at' => now(),
            ]);
            EnrollmentMark::query()->where('enrollment_item_id', $item->id)->delete();
            $this->audit->log('marks.retake', $item, ['attempt_no' => $no, 'percent' => $r['percent']]);

            return ['attempt_no' => $no];
        });
    }

    /**
     * Teachers enter marks in the programme's grading mode; storage is always obtained / max:
     * percent = value out of 100, letter and gpa = the chosen grade (band minimum), passfail = pass (exactly the pass mark) or fail (0).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function normalise(EnrollmentItem $item, array $rows): array
    {
        $settings = new CertificateSettings;
        $mode = $settings->gradingMode($item->loadMissing('enrollment')->enrollment->program_id);

        if ($mode === 'marks') {
            return $rows;
        }

        $pass = $settings->coursePassPercent($item->course_id);
        $bands = collect($settings->gradeBands())->keyBy('grade');

        return array_map(function (array $row) use ($mode, $pass, $bands, $settings) {
            if ($mode === 'percent') {
                return ['max' => 100] + $row;
            }

            if ($mode === 'passfail') {
                $v = $row['pass'] ?? null;

                return ['obtained' => $v === null || $v === '' ? null : (in_array($v, [true, 1, '1', 'pass'], true) ? $pass : 0), 'max' => 100] + $row;
            }

            $g = $row['grade'] ?? null;

            if ($g === null || $g === '') {
                return ['obtained' => null, 'max' => 100] + $row;
            }

            if ($g === $settings->failGrade()) {
                return ['obtained' => round($pass / 2, 2), 'max' => 100] + $row;
            }

            $band = $bands[$g] ?? throw new RuleViolation('marks_grade_unknown', __('Unknown grade :g.', ['g' => $g]));

            return ['obtained' => max($band['min'], $pass), 'max' => 100] + $row;
        }, $rows);
    }

    /**
     * @param  list<array{component_id: string, obtained: float|int|string|null, max?: float|int|string|null, remarks?: ?string}>  $rows
     * @return array{saved: int, removed: int}
     */
    public function save(EnrollmentItem $item, array $rows, User $by): array
    {
        if (AccessLock::locked($item)) {
            throw new RuleViolation('marks_locked', __('A certificate has already been issued for this enrolment. Revoke it before changing marks.'));
        }

        $rows = $this->normalise($item, $rows);
        $components = AssessmentComponent::query()->whereIn('id', array_column($rows, 'component_id'))->get()->keyBy('id');

        return DB::transaction(function () use ($item, $rows, $by, $components) {
            $saved = 0;
            $removed = 0;
            $existing = EnrollmentMark::query()->where('enrollment_item_id', $item->id)->get()->keyBy('component_id');

            foreach ($rows as $row) {
                $component = $components[$row['component_id']] ?? throw new RuleViolation('unknown_component', __('Unknown marks component.'));
                $obtained = $row['obtained'] ?? null;
                $current = $existing[$component->id] ?? null;

                if ($obtained === null || $obtained === '') {
                    if ($current) {
                        $current->delete();
                        $removed++;
                    }

                    continue;
                }

                $max = isset($row['max']) && $row['max'] !== '' ? (float) $row['max'] : (float) ($current?->max_marks ?? $component->max_marks);
                $obtained = round((float) $obtained, 2);

                if ($max <= 0 || $max > 999.99) {
                    throw new RuleViolation('marks_max_invalid', __('Maximum marks for :c must be between 1 and 999.', ['c' => $component->name]));
                }

                if ($obtained < 0 || $obtained > $max) {
                    throw new RuleViolation('marks_out_of_range', __('Marks for :c must be between 0 and :max.', ['c' => $component->name, 'max' => rtrim(rtrim(number_format($max, 2, '.', ''), '0'), '.')]));
                }

                $mark = $current ?? new EnrollmentMark;
                $mark->forceFill([
                    'id' => $mark->id ?? (string) Str::uuid7(),
                    'enrollment_item_id' => $item->id,
                    'component_id' => $component->id,
                    'obtained' => $obtained,
                    'max_marks' => $max,
                    'remarks' => isset($row['remarks']) && trim((string) $row['remarks']) !== '' ? mb_substr(trim((string) $row['remarks']), 0, 255) : null,
                    'entered_by' => $by->id,
                ])->save();
                $saved++;
            }

            $this->audit->log('marks.entered', $item, ['saved' => $saved, 'removed' => $removed]);

            return ['saved' => $saved, 'removed' => $removed];
        });
    }
}
