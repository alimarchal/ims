<?php

namespace App\Http\Controllers\Students;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Platform\Setting;
use App\Models\Student\Student;
use App\Services\Audit\AuditLogger;
use App\Services\Certificates\CertificateSettings;
use App\Services\Pdf\PdfFactory;
use App\Services\Students\Cards\CardFace;
use App\Services\Students\Cards\CardSettings;
use App\Services\Students\Cards\StudentCards;
use App\Services\Students\CardToken;
use App\Services\Students\StudentListQuery;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Student ID cards: bulk A4 sheets (selected students or the current list filter, e.g. one programme), card settings (institute
 * default + branch override) and the public card check /s/{token} (initials, programme, valid-until and status only).
 */
class CardController extends Controller
{
    /** GET /students/cards?ids[]=..  or  ?filter[program]=..  (+ design/color/orientation/photo_shape) */
    public function sheet(Request $request, StudentCards $cards): HttpResponse
    {
        $ids = array_values(array_filter((array) $request->query('ids', []), fn ($v) => is_string($v) && preg_match('/^[0-9a-f-]{36}$/i', $v)));
        $query = StudentListQuery::build($request, $request->user());
        if ($ids !== []) {
            $query->whereIn('students.id', $ids);
        }
        // MariaDB/MySQL allow no limit inside "in (subquery)"
        $students = Student::query()->whereIn('id', $query->toBase()->reorder()->limit(StudentCards::SHEET_MAX)->pluck('students.id'))
            ->orderBy('admission_no')->get();
        abort_if($students->isEmpty(), 404, __('No students to print.'));

        $tenant = app(CurrentTenant::class);
        $set = CardSettings::for($tenant->companyId(), $tenant->branchId())->with($request->query());
        if (! app()->runningUnitTests()) {
            set_time_limit(300); // up to 200 cards, each with a photo and a QR code
        }
        app(AuditLogger::class)->log('students.cards_printed', null, ['count' => $students->count(), 'design' => $set->design]);

        return PdfFactory::inline($cards->sheet($students, $set), 'student-cards-'.now()->format('Ymd-His').'.pdf');
    }

    public function edit(Request $request): Response
    {
        $tenant = app(CurrentTenant::class);
        $branchId = $this->branch($request);
        $overridden = $branchId ? DB::table('settings')->forCompany()->where('branch_id', $branchId)->where('key', 'like', 'cards.%')->pluck('key')->all() : [];
        $sample = Student::query()->orderBy('admission_no')->value('id');

        return Inertia::render('Students/CardSettings', [
            'values' => CardSettings::for($tenant->companyId(), $branchId)->values,
            'branch_id' => $branchId,
            'branches' => Branch::query()->whereIn('id', $tenant->accessibleBranchIds($request->user()))->orderBy('name')->get(['id', 'name', 'code']),
            'overridden' => array_map(fn ($k) => substr($k, 6), $overridden),
            'options' => ['designs' => CardSettings::DESIGNS, 'colors' => CardSettings::COLORS, 'orientations' => CardSettings::ORIENTATIONS,
                'logo_positions' => CardSettings::LOGO_POSITIONS, 'photo_shapes' => CardSettings::PHOTO_SHAPES,
                'front_fields' => CardSettings::FRONT_FIELDS, 'back_fields' => CardSettings::BACK_FIELDS],
            'signers' => array_map(fn ($s) => $s['name'], (new CertificateSettings)->signers()),
            'preview' => $sample ? route('students.pdf.id-card', $sample) : null,
        ]);
    }

    /** Live preview of unsaved settings with an invented student: the same HTML the PDF is printed from. */
    public function preview(Request $request, StudentCards $cards): JsonResponse
    {
        $tenant = app(CurrentTenant::class);
        $kind = $request->validate(['sample' => ['required', 'in:photo,plain,urdu']])['sample'];
        $set = CardSettings::from($request->validate(CardSettings::rules()));
        $card = $cards->sample($set, $kind, (string) $tenant->companyId(), (string) ($this->branch($request) ?? $tenant->branchId() ?? $tenant->accessibleBranchIds($request->user())[0]));

        return response()->json([
            'size' => CardFace::size($set),
            'sides' => array_map(fn ($side) => CardFace::render($card, $set, $side, 0, 0), $set->back ? ['front', 'back'] : ['front']),
        ]);
    }

    /** Back to the defaults: a branch uses the institute values again, the institute uses the built-in ones. */
    public function reset(Request $request): RedirectResponse
    {
        $branchId = $this->branch($request);
        DB::table('settings')->forCompany()->where('branch_id', $branchId)->where('key', 'like', 'cards.%')->delete();
        Setting::flush();
        app(AuditLogger::class)->log('settings.updated', null, ['group' => 'cards', 'branch_id' => $branchId, 'reset' => true]);

        return back(303)->with('success', __('Card settings are back to the defaults.'));
    }

    public function update(Request $request): RedirectResponse
    {
        $branchId = $this->branch($request);
        $data = $request->validate(CardSettings::rules());
        DB::transaction(function () use ($data, $branchId) {
            foreach ($data as $k => $v) {
                Setting::put('cards.'.$k, $v, 'cards', $branchId);
            }
        });
        app(AuditLogger::class)->log('settings.updated', null, ['group' => 'cards', 'branch_id' => $branchId, 'values' => $data]);

        return back(303)->with('success', __('Card settings saved.'));
    }

    /** Public: GET /s/{token}. No personal data: initials, programme, valid until, status. */
    public function check(string $token, CurrentTenant $tenant): HttpResponse
    {
        $id = CardToken::parse($token);
        $student = $id ? $tenant->withoutTenancy(fn () => Student::withTrashed()->withoutGlobalScopes()->with('status:id,code')->find($id)) : null;
        $card = null;
        if ($student) {
            $card = $tenant->runAs($student->company_id, $student->branch_id, function () use ($student) {
                $set = CardSettings::for($student->company_id, $student->branch_id);
                $v = StudentCards::validity($student, (int) $set->grace_days);
                $program = DB::table('enrollments as e')->join('programs as p', 'p.id', '=', 'e.program_id')->where('e.company_id', $student->company_id)
                    ->where('e.student_id', $student->id)->orderByRaw("case when e.status in ('active','frozen') then 0 else 1 end")->orderByDesc('e.enrolled_on')->value('p.name');
                $initials = collect([$student->first_name, $student->last_name])->filter()->map(fn ($n) => mb_strtoupper(mb_substr(trim((string) $n), 0, 1)).'.')->implode(' ');

                return ['initials' => $initials, 'program' => $program, 'valid_until' => $v['until']?->format('d M Y'), 'status' => $v['status'],
                    'institute' => DB::table('companies')->where('id', $student->company_id)->value('name')];
            });
        }

        return response()->view('students.card-check', ['card' => $card, 'nonce' => Vite::cspNonce()], $card ? 200 : 404)
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store');
    }

    private function branch(Request $request): ?string
    {
        $id = $request->input('branch_id', $request->query('branch_id'));
        if ($id === null || $id === '') {
            return null;
        }
        abort_unless(in_array($id, app(CurrentTenant::class)->accessibleBranchIds($request->user()), true), 404);

        return (string) $id;
    }
}
