<?php

namespace App\Http\Controllers\Certificates;

use App\Models\Academic\AssessmentComponent;
use App\Models\Academic\Course;
use App\Models\Academic\Program;
use App\Models\Platform\Setting;
use App\Services\Certificates\CertificateSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Grading rules: mode per programme, pass mark per course and per component, GPA points per grade. JSON, used by the settings "Grading" tab. */
class GradingSettingsController extends CertificatesController
{
    public function show(): JsonResponse
    {
        return response()->json($this->payload(new CertificateSettings));
    }

    public function update(Request $request): JsonResponse
    {
        $modes = CertificateSettings::GRADING_MODES;
        $data = $request->validate([
            'mode' => ['required', Rule::in($modes)],
            'programs' => ['present', 'array', 'max:500'],
            'programs.*' => ['nullable', Rule::in($modes)],
            'courses' => ['present', 'array', 'max:1000'],
            'courses.*' => ['nullable', 'numeric', 'between:0,100'],
            'components' => ['present', 'array', 'max:50'],
            'components.*' => ['nullable', 'numeric', 'between:0,100'],
            'gpa' => ['present', 'array', 'max:30'],
            'gpa.*' => ['nullable', 'numeric', 'between:0,10'],
        ]);

        $uuidKeys = fn (array $m) => array_filter($m, fn ($v, $k) => Str::isUuid((string) $k) && $v !== null && $v !== '', ARRAY_FILTER_USE_BOTH);
        DB::transaction(function () use ($data, $uuidKeys) {
            Setting::put('assessment.grading_mode', $data['mode'], 'assessment');
            Setting::put('assessment.program_grading', $uuidKeys($data['programs']), 'assessment');
            Setting::put('assessment.course_pass', array_map('floatval', $uuidKeys($data['courses'])), 'assessment');
            Setting::put('assessment.component_pass', array_map('floatval', $uuidKeys($data['components'])), 'assessment');
            Setting::put('assessment.gpa_points', array_map('floatval', array_filter($data['gpa'], fn ($v) => $v !== null && $v !== '')), 'assessment');
        });

        return response()->json($this->payload(new CertificateSettings));
    }

    /** @return array<string, mixed> */
    private function payload(CertificateSettings $s): array
    {
        $modeOf = $s->programGradingModes();
        $coursePass = $s->coursePassMap();
        $compPass = $s->componentPassMap();

        return [
            'mode' => $s->gradingMode(),
            'pass_percent' => $s->passPercent(),
            'programs' => Program::query()->orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'mode' => $modeOf[$p->id] ?? null])->all(),
            'courses' => Course::query()->orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'pass' => $coursePass[$c->id] ?? null])->all(),
            'components' => AssessmentComponent::query()->orderBy('sort')->orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'pass' => $compPass[$c->id] ?? null])->all(),
            'gpa' => $s->gpaTable(),
        ];
    }
}
