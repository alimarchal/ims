@php($m = fn ($v) => \App\Services\Pdf\Figure::money($v))
<html><head>@include('print.style')</head>
<body>
@include('print.footer', ['title' => 'Staff statement'])
@include('print.letterhead', ['title' => 'Staff Account Statement', 'period' => 'As at '.now()->format('d-M-Y')])
<table class="meta"><tr><td class="muted">Name</td><td class="bold">{{ $profile->name }}</td><td class="muted">&nbsp; Designation</td><td>{{ $profile->designation ?: '-' }}</td>
    <td class="muted">&nbsp; Joined</td><td>{{ $profile->joined_on->format('d-M-Y') }}</td>@if ($profile->left_on)<td class="muted">&nbsp; Left</td><td>{{ $profile->left_on->format('d-M-Y') }}</td>@endif</tr></table>
@if ($urdu)<p class="ur">یہ گوشوارہ آپ کی منظور شدہ تنخواہوں، ادائیگیوں، ایڈوانس اور سیکیورٹی ڈپازٹ کی تفصیل ہے۔</p>@endif

<h2>Payslips</h2>
<table class="grid">
    <thead><tr><th>Month</th><th>Payroll</th><th class="right">Earnings</th><th class="right">Deductions</th><th class="right">Security held</th><th class="right">Advance recovered</th><th class="right">Net</th><th>Paid</th></tr></thead>
    @forelse ($slips as $s)
        <tr><td>{{ \App\Services\Payroll\PayPeriod::title($s->starts_on, $s->ends_on) }}</td><td>{{ $s->number }}</td><td class="right">{{ $m($s->earnings) }}</td><td class="right">{{ $m($s->deductions) }}</td>
            <td class="right">{{ $m($s->retention) }}</td><td class="right">{{ $m($s->recovery) }}</td><td class="right bold">{{ $m($s->net) }}</td>
            <td class="small">{{ $s->paid_on ? \Carbon\Carbon::parse($s->paid_on)->format('d-M-Y').' '.$s->paid_method.' '.$s->payment_voucher : 'unpaid' }}</td></tr>
    @empty
        <tr><td colspan="8" class="muted">No approved payroll yet.</td></tr>
    @endforelse
    <tr class="total"><td colspan="2">Totals</td><td class="right">{{ $m($totals['earnings']) }}</td><td colspan="3"></td><td class="right">{{ $m($totals['net']) }}</td><td class="small">unpaid {{ $m($totals['unpaid']) }}</td></tr>
</table>

<h2>Advances and loans</h2>
<table class="grid">
    <thead><tr><th>Given on</th><th>Kind</th><th>Voucher</th><th class="right">Amount</th><th class="right">Instalment</th><th class="right">Recovered</th><th class="right">Outstanding</th></tr></thead>
    @forelse ($advances as $a)
        <tr><td>{{ \Carbon\Carbon::parse($a->given_on)->format('d-M-Y') }}</td><td>{{ ucfirst($a->kind) }}</td><td>{{ $a->voucher_number }}</td><td class="right">{{ $m($a->amount) }}</td>
            <td class="right">{{ $m($a->instalment) }}</td><td class="right">{{ $m($a->recovered) }}</td><td class="right bold">{{ $m($a->outstanding) }}</td></tr>
    @empty
        <tr><td colspan="7" class="muted">No advances.</td></tr>
    @endforelse
</table>

<h2>Security deposit</h2>
<table class="grid">
    <thead><tr><th>Date</th><th>Entry</th><th>Note</th><th class="right">Held</th><th class="right">Returned</th><th class="right">Balance</th></tr></thead>
    @forelse ($security as $e)
        <tr><td>{{ \Carbon\Carbon::parse($e->entry_on)->format('d-M-Y') }}</td><td>{{ ['retain' => 'Held from pay', 'release' => 'Released in pay', 'refund' => 'Refunded'][$e->kind] }}</td>
            <td class="small">{{ trim($e->note.' '.$e->voucher_number) }}</td>
            <td class="right">{{ $e->kind === 'retain' ? $m($e->amount) : '' }}</td><td class="right">{{ $e->kind !== 'retain' ? $m($e->amount) : '' }}</td><td class="right">{{ $m($e->balance) }}</td></tr>
    @empty
        <tr><td colspan="6" class="muted">Nothing held.</td></tr>
    @endforelse
</table>
<p>Unpaid salary: <b>Rs {{ $m($totals['unpaid']) }}</b> &nbsp; Advances outstanding: <b>Rs {{ $m($totals['advances']) }}</b> &nbsp; Security deposit held: <b>Rs {{ $m($totals['security']) }}</b></p>
@include('print.signatures', ['signs' => ['Prepared by', 'Checked by', 'Staff member']])
</body></html>
