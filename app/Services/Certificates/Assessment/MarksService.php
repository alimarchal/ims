<?php

namespace App\Services\Certificates\Assessment;

use App\Exceptions\RuleViolation;
use App\Models\Academic\AssessmentComponent;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\EnrollmentMark;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Certificates\CertificateSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Reads and writes enrollment_marks of one course run. One row per (course run, component); max_marks is a snapshot. */
final class MarksService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return \Illuminate\Support\Collection<int, AssessmentComponent> */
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

        $calc = new ResultCalculator(new CertificateSettings);

        return [
            'item' => [
                'id' => $item->id,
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
            ])->values()->all(),
            'result' => $calc->course($item),
            'pass_percent' => (new CertificateSettings)->passPercent(),
            'bands' => (new CertificateSettings)->gradeBands(),
        ];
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
