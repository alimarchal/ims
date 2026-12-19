@php
    $T = $urdu ? [
        'title' => 'تنخواہ کی پرچی', 'month' => 'مہینہ', 'name' => 'نام', 'designation' => 'عہدہ', 'cnic' => 'شناختی کارڈ', 'account' => 'بینک اکاؤنٹ',
        'earnings' => 'آمدنی', 'deductions' => 'کٹوتیاں', 'total_earn' => 'کل آمدنی', 'total_ded' => 'کل کٹوتی', 'net' => 'خالص ادائیگی',
        'paid' => 'ادا شدہ', 'unpaid' => 'ابھی ادا نہیں ہوئی', 'security' => 'سیکیورٹی ڈپازٹ (کل جمع)', 'sign_staff' => 'وصول کنندہ کے دستخط', 'sign_office' => 'مجاز دستخط',
        'payroll' => 'پے رول', 'none' => '—', 'draft' => 'مسودہ — ابھی منظور نہیں ہوا',
    ] : [
        'title' => 'Payslip', 'month' => 'Month', 'name' => 'Name', 'designation' => 'Designation', 'cnic' => 'CNIC', 'account' => 'Bank account',
        'earnings' => 'Earnings', 'deductions' => 'Deductions', 'total_earn' => 'Total earnings', 'total_ded' => 'Total deductions', 'net' => 'Net pay',
        'paid' => 'Paid', 'unpaid' => 'Not paid yet', 'security' => 'Security deposit held (total)', 'sign_staff' => 'Received by', 'sign_office' => 'Authorised signature',
        'payroll' => 'Payroll', 'none' => '-', 'draft' => 'DRAFT - not approved yet',
    ];
    $K = $urdu ? [
        'base' => 'بنیادی تنخواہ', 'share' => 'فیس میں حصہ', 'per_class' => 'فی کلاس', 'per_hour' => 'فی گھنٹہ', 'per_student' => 'فی طالب علم', 'allowance' => 'الاؤنس',
        'bonus' => 'بونس', 'release' => 'سیکیورٹی واپسی', 'clawback' => 'فیس واپسی کا حصہ', 'absence' => 'غیر حاضری', 'fine' => 'جرمانہ', 'deduction' => 'دیگر کٹوتی',
        'advance' => 'ایڈوانس کی قسط', 'retention' => 'سیکیورٹی ڈپازٹ',
    ] : [];
    $money = fn ($v) => number_format((float) $v, 2);
    $dir = $urdu ? 'rtl' : 'ltr';
    $al = $urdu ? 'left' : 'right';
@endphp
<html><head>@include('billing.pdf._style')
<style>
    .slip { direction: {{ $dir }}; }
    .slip td, .slip th { text-align: {{ $urdu ? 'right' : 'left' }}; }
    .slip .amt { text-align: {{ $al }}; white-space: nowrap; }
    .netbox { border: 1.6px solid #000; padding: 3mm; font-size: 13pt; font-weight: bold; }
    .ur, .slip.ur td, .slip.ur th { font-family: {{ $fonts['urdu'] }}; font-size: 12.5pt; }
    .num { font-family: {{ $fonts['sans'] }}; font-size: 9.5pt; }
</style>
</head>
<body>
@include('payroll.pdf._footer')
@foreach ($slips as $s)
    @php $line = $s['line']; @endphp
    @if (! $loop->first)<pagebreak />@endif
    @include('billing.pdf._header', ['title' => 'Payslip', 'number' => $run->number])
    <div class="slip {{ $urdu ? 'ur' : '' }}">
        @if ($urdu)<div class="ur bold" style="font-size: 15pt; text-align: right; margin-bottom: 2mm;">{{ $T['title'] }}</div>@endif
        @if ($run->status === 'draft')<p class="stamp center">{{ $T['draft'] }}</p>@endif
        <table class="meta" width="100%">
            <tr><td width="18%" class="muted">{{ $T['name'] }}</td><td class="bold">{{ $line->name }}</td>
                <td width="18%" class="muted">{{ $T['month'] }}</td><td class="bold num">{{ $run->period->format('F Y') }}</td></tr>
            <tr><td class="muted">{{ $T['designation'] }}</td><td>{{ $line->designation ?: $T['none'] }}</td>
                <td class="muted">{{ $T['cnic'] }}</td><td class="num">{{ $s['profile']?->cnic ?: $T['none'] }}</td></tr>
            @if ($s['profile']?->bank_account)
                <tr><td class="muted">{{ $T['account'] }}</td><td class="num" colspan="3">{{ $s['profile']->bank_account }}</td></tr>
            @endif
        </table>

        <table width="100%" style="margin-top: 4mm;"><tr>
            <td width="50%" style="vertical-align: top; padding-{{ $urdu ? 'left' : 'right' }}: 3mm;">
                <table class="grid">
                    <thead><tr><th>{{ $T['earnings'] }}</th><th class="amt">Rs</th></tr></thead>
                    @forelse ($s['earnings'] as $i)
                        <tr><td>@if ($urdu){{ $K[$i->kind] ?? $i->label }}<div class="num small muted" style="direction: ltr; text-align: right;">{{ $i->label }}</div>@else{{ $i->label }}@endif</td>
                            <td class="amt num">{{ $money($i->amount) }}</td></tr>
                    @empty
                        <tr><td colspan="2" class="muted">{{ $T['none'] }}</td></tr>
                    @endforelse
                    <tr class="total"><td>{{ $T['total_earn'] }}</td><td class="amt num">{{ $money($line->earnings) }}</td></tr>
                </table>
            </td>
            <td width="50%" style="vertical-align: top; padding-{{ $urdu ? 'right' : 'left' }}: 3mm;">
                <table class="grid">
                    <thead><tr><th>{{ $T['deductions'] }}</th><th class="amt">Rs</th></tr></thead>
                    @forelse ($s['deductions'] as $i)
                        <tr><td>@if ($urdu){{ $K[$i->kind] ?? $i->label }}<div class="num small muted" style="direction: ltr; text-align: right;">{{ $i->label }}</div>@else{{ $i->label }}@endif @if ($i->is_manual && $i->reason) <span class="small muted">({{ $i->reason }})</span>@endif</td>
                            <td class="amt num">{{ $money($i->amount) }}</td></tr>
                    @empty
                        <tr><td colspan="2" class="muted">{{ $T['none'] }}</td></tr>
                    @endforelse
                    <tr class="total"><td>{{ $T['total_ded'] }}</td><td class="amt num">{{ $money((float) $line->deductions + (float) $line->retention + (float) $line->recovery) }}</td></tr>
                </table>
            </td>
        </tr></table>

        <table width="100%" style="margin-top: 5mm;"><tr>
            <td class="netbox">{{ $T['net'] }}: <span class="num" style="font-size: 13pt;">Rs {{ $money($line->net) }}</span>
                <div class="small" style="font-weight: normal;">{{ $urdu ? $s['words_ur'] : $s['words_en'] }}</div></td>
        </tr></table>

        <table class="meta" width="100%" style="margin-top: 3mm;">
            <tr><td width="50%">{{ $line->paid_on ? $T['paid'].': ' : $T['unpaid'] }}@if ($line->paid_on)<span class="num">{{ $line->paid_on->format('d-M-Y') }} ({{ $line->paid_method }}{{ $line->payment_voucher ? ', '.$line->payment_voucher : '' }})</span>@endif</td>
                <td>{{ $T['security'] }}: <span class="num">Rs {{ $money($s['security_balance']) }}</span></td></tr>
        </table>

        <table width="100%" style="margin-top: 22mm;"><tr>
            <td width="45%" class="center" style="border-top: 0.8px solid #000;">{{ $T['sign_staff'] }}</td><td width="10%"></td>
            <td width="45%" class="center" style="border-top: 0.8px solid #000;">{{ $T['sign_office'] }}</td>
        </tr></table>
    </div>
@endforeach
</body></html>
