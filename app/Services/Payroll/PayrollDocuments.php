<?php

namespace App\Services\Payroll;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\PayrollRun;
use App\Models\Payroll\PayrollRunItem;
use App\Models\Payroll\PayrollRunLine;
use App\Services\Billing\AmountInWords;
use App\Services\Pdf\Figure;
use App\Services\Pdf\Letterhead;
use App\Services\Pdf\ListDocument;
use App\Services\Pdf\PdfFactory;
use App\Support\Database\Sql;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Printable payroll documents (A4, black-and-white friendly by default): payslips (one page per person, English or Urdu),
 * branch summary sheet of a payroll, and a person's statement (payslips, advances, security deposit ledger).
 */
class PayrollDocuments
{
    public const EARNINGS = ['base', 'share', 'per_class', 'per_hour', 'per_student', 'allowance', 'bonus', 'release'];

    public function __construct(private readonly PdfFactory $pdf) {}

    /** @param Collection<int, PayrollRunLine> $lines */
    public function payslips(PayrollRun $run, Collection $lines, bool $urdu = false, bool $bw = true, string $format = PdfFactory::A4): string
    {
        $items = PayrollRunItem::query()->whereIn('line_id', $lines->pluck('id'))->where('amount', '>', 0)->orderBy('sort')->get()->groupBy('line_id');
        $profiles = PayrollProfile::withoutGlobalScopes()->whereIn('id', $lines->pluck('profile_id'))->get()->keyBy('id');
        $fees = DB::table('payroll_share_basis as b')->leftJoin('students as s', 's.id', '=', 'b.student_id')->leftJoin('courses as c', 'c.id', '=', 'b.course_id')
            ->whereIn('b.line_id', $lines->pluck('id'))->where('b.left_out', false)->orderBy('s.first_name')->orderByRaw(Sql::order('s.last_name'))->orderBy('b.basis_on')
            ->get(['b.line_id', 'b.basis_on', 'b.fee_amount', 'b.weight_share', 'b.percent', 'b.share_amount', 's.first_name', 's.last_name', 's.admission_no', 'c.name as course'])->groupBy('line_id');
        $typeNames = $urdu ? DB::table('payroll_item_types')->where('company_id', $run->company_id)->whereNotNull('name_ur')->pluck('name_ur', 'name')->all() : [];
        $slips = $lines->map(function ($line) use ($items, $profiles, $run, $fees, $urdu, $typeNames) {
            $own = $items->get($line->id, collect())->each(function ($i) use ($urdu, $typeNames): void {
                $i->how = PayExplain::how(['meta' => $i->meta] + $i->getAttributes(), $urdu);
                $i->type_ur = $typeNames[$i->meta['type'] ?? explode(':', $i->label)[0]] ?? (($i->meta['carried'] ?? false) ? 'پچھلی تنخواہوں سے واجب رقم' : null);
            });

            return [
                'line' => $line,
                'profile' => $profiles->get($line->profile_id),
                'earnings' => $own->filter(fn ($i) => in_array($i->kind, self::EARNINGS, true))->values(),
                'deductions' => $own->reject(fn ($i) => in_array($i->kind, self::EARNINGS, true))->values(),
                'fees' => $fees->get($line->id, collect()),
                'security_balance' => Paisa::money(SecurityLedger::balanceCents($run->company_id, $line->profile_id)),
                'words_en' => (float) $line->net < 0 ? 'Nothing is paid now. This amount is taken off the next payrolls.' : AmountInWords::english((string) $line->net),
                'words_ur' => (float) $line->net < 0 ? 'ابھی کوئی ادائیگی نہیں۔ یہ رقم اگلی تنخواہوں سے کاٹی جائے گی۔' : AmountInWords::urdu((string) $line->net),
            ];
        });

        if ($format === PdfFactory::RECEIPT_80MM) {
            return $this->rollPayslips($run, $slips, $urdu);
        }

        return $this->pdf->fromView('payroll.pdf.payslip', $this->common($run->branch_id) + ['run' => $run, 'slips' => $slips, 'urdu' => $urdu],
            PdfFactory::A4, $bw, 'Payslips '.$run->number);
    }

    /** One 80 mm slip per person. @param Collection<int, array<string, mixed>> $slips */
    private function rollPayslips(PayrollRun $run, Collection $slips, bool $urdu): string
    {
        $T = $urdu
            ? ['title' => 'تنخواہ کی پرچی', 'draft' => 'مسودہ — ابھی منظور نہیں ہوا', 'name' => 'نام', 'job' => 'عہدہ', 'earnings' => 'آمدنی', 'deductions' => 'کٹوتیاں', 'net' => 'خالص ادائیگی', 'paid' => 'ادا شدہ', 'unpaid' => 'ابھی ادا نہیں ہوئی', 'security' => 'سیکیورٹی ڈپازٹ (کل جمع)', 'signs' => ['وصول کنندہ', 'مجاز دستخط']]
            : ['title' => 'Payslip', 'draft' => 'DRAFT - not approved yet', 'name' => 'Name', 'job' => 'Designation', 'earnings' => 'Earnings', 'deductions' => 'Deductions', 'net' => 'Net pay', 'paid' => 'Paid', 'unpaid' => 'Not paid yet', 'security' => 'Security deposit held (total)', 'signs' => ['Received by', 'Authorised']];
        $columns = [['key' => 'label', 'text' => ''], ['key' => 'amount', 'text' => '', 'type' => 'money', 'decimals' => 2]];
        $rows = fn (Collection $items) => $items->map(fn ($i) => ['label' => implode("\n", array_filter([($urdu ? $i->type_ur : null) ?? $i->label, $i->how])), 'amount' => $i->amount])->all();

        return app(ListDocument::class)->slips($slips->map(fn (array $s) => $this->common($run->branch_id) + [
            'rtl' => $urdu, 'title' => $T['title'], 'period' => $run->title(), 'printed_by' => auth()->user()?->name, 'signs' => $T['signs'],
            'details' => $run->status === 'draft' ? [$T['draft']] : [],
            'pairs' => [[$T['name'], $s['line']->name], [$T['job'], $s['line']->designation], [$T['net'].' Rs', Figure::money($s['line']->net)],
                [$s['line']->paid_on ? $T['paid'] : $T['unpaid'], $s['line']->paid_on ? $s['line']->paid_on->format('d-M-Y') : ' '], [$T['security'], Figure::money($s['security_balance'])]],
            'notes' => [$urdu ? $s['words_ur'] : $s['words_en']],
            'sections' => array_values(array_filter([
                ['heading' => $T['earnings']] + ListDocument::section($columns, $rows($s['earnings']), ['amount' => $s['line']->earnings]),
                $s['deductions']->isEmpty() ? null : ['heading' => $T['deductions']] + ListDocument::section($columns, $rows($s['deductions']), ['amount' => (float) $s['line']->deductions + (float) $s['line']->retention + (float) $s['line']->recovery]),
            ])),
        ])->values()->all(), 'Payslips '.$run->number);
    }

    public function summary(PayrollRun $run, bool $bw = true): string
    {
        $lines = DB::table('payroll_run_lines as l')->where('l.run_id', $run->id)
            ->leftJoin(DB::raw("(SELECT line_id,
                    SUM(CASE WHEN kind = 'base' THEN amount END) AS base,
                    SUM(CASE WHEN kind = 'share' THEN amount END) AS share,
                    SUM(CASE WHEN kind IN ('per_class', 'per_hour', 'per_student') THEN amount END) AS classes,
                    SUM(CASE WHEN kind IN ('allowance', 'bonus', 'release') THEN amount END) AS other
                FROM payroll_run_items GROUP BY line_id) AS k"), 'k.line_id', '=', 'l.id')
            ->orderBy('l.name')
            ->get(['l.name', 'l.designation', 'k.base', 'k.share', 'k.classes', 'k.other', 'l.earnings', 'l.deductions', 'l.retention', 'l.recovery', 'l.net', 'l.paid_on', 'l.paid_method']);
        $sum = fn (string $k) => Paisa::money($lines->sum(fn ($l) => Paisa::of($l->{$k} ?? 0)));
        $totals = collect(['base', 'share', 'classes', 'other', 'earnings', 'deductions', 'retention', 'recovery', 'net'])->mapWithKeys(fn ($k) => [$k => $sum($k)])->all();
        $totals['paid'] = Paisa::money($lines->whereNotNull('paid_on')->sum(fn ($l) => Paisa::of($l->net)));

        return $this->pdf->fromView('payroll.pdf.summary', $this->common($run->branch_id) + ['run' => $run, 'lines' => $lines, 'totals' => $totals],
            PdfFactory::A4_LANDSCAPE, $bw, 'Payroll summary '.$run->number);
    }

    /** @param list<string> $branchIds */
    public function statement(PayrollProfile $profile, array $branchIds, bool $urdu = false, bool $bw = true): string
    {
        $slips = DB::table('payroll_run_lines as l')->join('payroll_runs as r', 'r.id', '=', 'l.run_id')
            ->where('l.company_id', $profile->company_id)->where('l.profile_id', $profile->id)->whereIn('r.branch_id', $branchIds)->whereIn('r.status', ['posted', 'paid'])
            ->orderBy('r.starts_on')
            ->get(['r.number', 'r.starts_on', 'r.ends_on', 'l.earnings', 'l.deductions', 'l.retention', 'l.recovery', 'l.net', 'l.paid_on', 'l.paid_method', 'l.payment_voucher']);
        $advances = DB::table('payroll_advances')->where('company_id', $profile->company_id)->where('profile_id', $profile->id)->whereIn('branch_id', $branchIds)
            ->where('status', '<>', 'void')->orderBy('given_on')->get(['id', 'kind', 'amount', 'instalment', 'given_on', 'status', 'voucher_number', 'reason'])
            ->map(function ($a) use ($profile) {
                $a->recovered = Paisa::money(AdvanceLedger::recoveredCents($profile->company_id, $a->id));
                $a->outstanding = Paisa::money(Paisa::of($a->amount) - Paisa::of($a->recovered));

                return $a;
            });
        $running = 0;
        $security = DB::table('payroll_security_entries')->where('company_id', $profile->company_id)->where('profile_id', $profile->id)->whereIn('branch_id', $branchIds)
            ->orderBy('entry_on')->orderBy('created_at')->get(['kind', 'amount', 'entry_on', 'note', 'voucher_number'])
            ->map(function ($e) use (&$running) {
                $running += ($e->kind === 'retain' ? 1 : -1) * Paisa::of($e->amount);
                $e->balance = Paisa::money($running);

                return $e;
            });
        $totals = [
            'earnings' => Paisa::money($slips->sum(fn ($s) => Paisa::of($s->earnings))),
            'net' => Paisa::money($slips->sum(fn ($s) => max(0, Paisa::of($s->net)))),   // below zero = carried into a later payslip
            'paid' => Paisa::money($slips->whereNotNull('paid_on')->sum(fn ($s) => Paisa::of($s->net))),
            'unpaid' => Paisa::money($slips->whereNull('paid_on')->sum(fn ($s) => max(0, Paisa::of($s->net)))),
            'advances' => Paisa::money($advances->sum(fn ($a) => Paisa::of($a->outstanding))),
            'security' => Paisa::money($running),
        ];

        return $this->pdf->fromView('payroll.pdf.statement', $this->common($profile->branch_id) + [
            'profile' => $profile, 'slips' => $slips, 'advances' => $advances, 'security' => $security, 'totals' => $totals, 'urdu' => $urdu,
        ], PdfFactory::A4, $bw, 'Statement '.$profile->name);
    }

    private function common(string $branchId): array
    {
        $branch = Branch::withoutGlobalScopes()->find($branchId);
        $company = $branch ? Company::query()->find($branch->company_id) : null;

        return ['company' => $company, 'branch' => $branch, 'logo' => Letterhead::logo($company), 'qr' => null, 'printed_at' => now()->format('d-M-Y H:i')];
    }
}
