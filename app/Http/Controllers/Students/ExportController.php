<?php

namespace App\Http\Controllers\Students;

use App\Http\Controllers\Controller;
use App\Models\Student\ContactPoint;
use App\Models\Student\Student;
use App\Services\Audit\AuditLogger;
use App\Services\Students\ContactNormalizer;
use App\Services\Students\StudentListQuery;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Streamed CSV of the filtered student list (constant memory: chunks of 500 with eager loads per chunk). */
class ExportController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        $user = $request->user();
        $query = StudentListQuery::build($request, $user)->with([
            'status:id,label_en', 'branch:id,code', 'district:id,name', 'qualification:id,name',
            'contactPoints' => fn ($q) => $q->select(['id', 'company_id', 'student_id', 'kind', 'value', 'is_primary', 'whatsapp_opt_in'])->where('is_active', true),
            'studentGuardians' => fn ($q) => $q->where('is_primary', true),
            'studentGuardians.guardian:id,name',
            'studentGuardians.guardian.contactPoints' => fn ($q) => $q->select(['id', 'company_id', 'guardian_id', 'kind', 'value', 'is_primary'])->where('kind', 'mobile'),
        ]);
        StudentListQuery::withDues($query);
        app(AuditLogger::class)->log('students.exported', null, ['filters' => $request->query('filter', [])]);

        $headers = ['Admission no', 'First name', 'Last name', 'Gender', 'Date of birth', 'CNIC', 'Mobile', 'WhatsApp', 'E-mail',
            'Guardian', 'Relationship', 'Guardian mobile', 'District', 'Qualification', 'Status', 'Branch', 'Admitted on', 'Dues'];

        return response()->streamDownload(function () use ($query, $headers): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel (Urdu names)
            fputcsv($out, $headers);

            $query->getEloquentBuilder()->reorder()->lazyById(500, 'students.id', 'id')->each(function (Student $s) use ($out): void {
                $contacts = $s->contactPoints;
                $mobile = $contacts->first(fn (ContactPoint $c) => $c->kind->value === 'mobile' && $c->is_primary) ?? $contacts->first(fn (ContactPoint $c) => $c->kind->value === 'mobile');
                $wa = $contacts->first(fn (ContactPoint $c) => $c->whatsapp_opt_in);
                $email = $contacts->first(fn (ContactPoint $c) => $c->kind->value === 'email');
                $sg = $s->studentGuardians->first();
                $gMobile = $sg?->guardian?->contactPoints->first();

                fputcsv($out, array_map([self::class, 'safe'], [
                    $s->admission_no, $s->first_name, $s->last_name, $s->gender->value, $s->dob?->toDateString(), $s->cnic_formatted,
                    $mobile ? ContactNormalizer::display($mobile->value) : '', $wa ? ContactNormalizer::display($wa->value) : '', $email?->value,
                    $sg?->guardian?->name, $sg?->relationship->value, $gMobile ? ContactNormalizer::display($gMobile->value) : '',
                    $s->district?->name, $s->qualification?->name, $s->status?->label_en, $s->branch?->code, $s->admitted_on->toDateString(),
                    (string) ($s->getAttribute('dues') ?? '0'),
                ]));
            });

            fclose($out);
        }, 'students-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** CSV/formula injection guard. */
    public static function safe(mixed $v): string
    {
        $v = (string) ($v ?? '');

        return $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
    }
}
