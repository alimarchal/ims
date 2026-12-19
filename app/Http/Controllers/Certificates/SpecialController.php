<?php

namespace App\Http\Controllers\Certificates;

use App\Http\Requests\Certificates\SpecialCertificateRequest;
use App\Models\Platform\Setting;
use App\Models\Student\Student;
use App\Services\Certificates\CertificateSettings;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Certificates\Special\RecipientList;
use App\Services\Certificates\Special\SpecialCertificateIssuer;
use App\Services\Certificates\Special\SpecialTypes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Special / one-off certificates: training, workshop, seminar, internship, participation, achievement, appreciation, winner. */
class SpecialController extends CertificatesController
{
    public function __construct(private readonly SpecialCertificateIssuer $issuer, private readonly CertificateSettings $settings) {}

    public function wizard(Request $request): Response
    {
        return Inertia::render('Certificates/Special/Wizard', [
            'types' => SpecialTypes::catalog(),
            'field_labels' => collect(SpecialTypes::FIELDS)->map(fn ($l) => $l[0])->all(),
            'templates' => collect(CertificateTemplates::all())->map(fn ($t) => ['key' => $t['key'], 'name' => $t['name'], 'description' => $t['description'], 'orientation' => $t['orientation'], 'thumb' => route('certificates.templates.thumbnail', $t['key'])])->values(),
            'defaults' => ['language' => $this->settings->defaultLanguage(), 'bw' => $this->settings->defaultBlackAndWhite(), 'photo' => $this->settings->photoDefault(null)],
            'signers' => collect($this->settings->signers())->map(fn ($s) => ['name' => $s['name'], 'title' => $s['title']])->all(),
            'type' => in_array($request->query('type'), SpecialTypes::keys(), true) ? $request->query('type') : 'training',
            'can_settings' => $this->user($request)->can('certificates.settings'),
        ]);
    }

    /** Student typeahead for the recipient picker. */
    public function students(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $like = '%'.addcslashes($q, '%_\\').'%';
        $rows = Student::query()->where(fn ($w) => $w->where('first_name', 'ilike', $like)->orWhere('last_name', 'ilike', $like)->orWhere('admission_no', 'ilike', $like))
            ->orderBy('first_name')->limit(15)->get();

        return response()->json(['data' => $rows->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->full_name, 'admission_no' => $s->admission_no])->all()]);
    }

    public function preview(SpecialCertificateRequest $request): HttpResponse
    {
        $in = $request->event();
        $first = $this->recipients($request)[0] ?? ['name' => 'Recipient Name'];
        $pdf = $this->issuer->preview($in + $first + ['photo_file' => $request->file('photo_file')]);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="preview.pdf"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function store(SpecialCertificateRequest $request): JsonResponse
    {
        $recipients = $this->recipients($request);

        if ($recipients === []) {
            return response()->json(['message' => __('Add at least one recipient.'), 'errors' => ['list' => [__('Add at least one recipient.')]]], 422);
        }

        if ($request->input('mode') === 'manual') {
            $recipients[0]['photo_file'] = $request->file('photo_file');
        }

        $results = $this->issuer->issueMany($request->event(), $recipients, $this->user($request));

        return response()->json(['results' => $results, 'issued' => count(array_filter($results, fn ($r) => $r['ok'])), 'failed' => count(array_filter($results, fn ($r) => ! $r['ok']))]);
    }

    /** Save which optional fields a type shows (institute default). */
    public function fields(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(SpecialTypes::keys())], 'fields' => ['present', 'array'], 'fields.*' => [Rule::in(array_keys(SpecialTypes::FIELDS))]]);
        Setting::put('certificates.special_fields.'.$data['type'], array_values(array_unique($data['fields'])), 'certificates');

        return response()->json(['fields' => SpecialTypes::fields($data['type'])]);
    }

    /** @return list<array<string, mixed>> */
    private function recipients(SpecialCertificateRequest $request): array
    {
        return match ($request->input('mode')) {
            'student' => array_map(fn ($id) => ['student_id' => $id], array_values((array) $request->input('student_ids', []))),
            'bulk' => RecipientList::parse((string) $request->input('list', '')),
            default => [array_filter(['name' => $request->input('name'), 'name_ur' => $request->input('name_ur'), 'father' => $request->input('father'), 'organisation' => $request->input('organisation'), 'cnic' => $request->input('cnic')], fn ($v) => $v !== null && $v !== '')],
        };
    }
}
