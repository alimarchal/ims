<?php

namespace App\Services\Accounting\Concerns;

use Alimarchal\LaravelChartOfAccounts\Models\Company as LedgerCompany;
use Alimarchal\LaravelChartOfAccounts\Services\LedgerChainService;
use Alimarchal\LaravelChartOfAccounts\Support\Money;
use App\Support\Database\Sql;
use Illuminate\Support\Facades\DB;

/**
 * `php artisan ims:accounting:verify`: proves the books are sound for one institute.
 *  1. every posted entry balances (debits = credits, base currency);
 *  2. every posted entry carries a branch (except a year-end closing entry, which is for the whole institute), and every ledger
 *     object booked for an IMS document carries THAT document's branch (document, payment and journal entry alike): no cross-branch
 *     contamination;
 *  3. nothing is missing or stale: issued invoices, posted receipts and refunds are in the ledger, voided ones are voided there;
 *  4. student ledger (IMS invoices - payments + refunds) = sub-ledger (party documents and receipts) per student;
 *  5. per branch: the receivable control accounts in the general ledger = the sub-ledger of that branch;
 *  6. the package's hash chain: no posted entry was changed, removed or slipped in behind the application (entries posted before the
 *     chain existed, package 3.10.0, are not covered).
 */
trait VerifiesBooks
{
    /**
     * @return array{checks: array<string, int>, problems: list<array{check: string, detail: string}>}
     */
    public function verify(string $imsCompanyId): array
    {
        return $this->inCompany($imsCompanyId, function (LedgerCompany $company) use ($imsCompanyId): array {
            $problems = [];
            $checks = [];
            $add = function (string $check, string $detail) use (&$problems): void {
                $problems[] = ['check' => $check, 'detail' => $detail];
            };

            // 1. balanced entries
            $unbalanced = DB::table('accounting_journal_entries as je')->join('accounting_journal_entry_lines as l', 'l.journal_entry_id', '=', 'je.id')
                ->where('je.company_id', $company->id)->where('je.status', 'posted')
                ->groupBy('je.id', 'je.voucher_number')->havingRaw('SUM(l.base_debit) <> SUM(l.base_credit)')
                ->get(['je.id', 'je.voucher_number']);
            $checks['entries'] = (int) DB::table('accounting_journal_entries')->where('company_id', $company->id)->where('status', 'posted')->count();
            foreach ($unbalanced as $row) {
                $add('balanced', "Entry {$row->voucher_number} (#{$row->id}) does not balance.");
            }

            // 2a. no entry without a branch
            foreach (DB::table('accounting_journal_entries')->where('company_id', $company->id)->where('status', 'posted')->whereNull('branch_id')->where('is_closing_entry', false)->limit(50)->get(['id', 'voucher_number']) as $row) {
                $add('branch', "Entry {$row->voucher_number} (#{$row->id}) has no branch.");
            }

            // 2b. ledger branch = IMS document branch, for every booked object and its journal entry
            $sameBranch = Sql::same('b.accounting_branch_id', 'COALESCE(d.branch_id, pp.branch_id, je.branch_id)');
            $sameEntry = Sql::same('b.accounting_branch_id', 'COALESCE(dje.branch_id, pje.branch_id, je.branch_id)');
            $mismatch = DB::select(<<<SQL
SELECT p.source_type, p.source_id, p.role, b.accounting_branch_id AS expected,
       COALESCE(d.branch_id, pp.branch_id, je.branch_id) AS booked, COALESCE(dje.branch_id, pje.branch_id, je.branch_id) AS entry_branch
FROM acc_postings p
JOIN branches b ON b.company_id = p.company_id AND b.id = p.branch_id
LEFT JOIN accounting_party_documents d ON d.id = p.accounting_document_id
LEFT JOIN accounting_journal_entries dje ON dje.id = d.journal_entry_id
LEFT JOIN accounting_party_payments pp ON pp.id = p.accounting_payment_id
LEFT JOIN accounting_journal_entries pje ON pje.id = pp.journal_entry_id
LEFT JOIN accounting_journal_entries je ON je.id = p.journal_entry_id
WHERE p.company_id = ?
  AND NOT ({$sameBranch} AND {$sameEntry})
LIMIT 100
SQL, [$imsCompanyId]);
            foreach ($mismatch as $row) {
                $add('branch', "{$row->source_type} {$row->source_id} ({$row->role}) is booked to branch #{$row->booked} / entry branch #{$row->entry_branch}, expected #{$row->expected}.");
            }
            $checks['postings'] = (int) DB::table('acc_postings')->where('company_id', $imsCompanyId)->count();

            // 3. missing / stale
            $missingInvoices = DB::select(<<<'SQL'
SELECT i.id, i.number FROM invoices i
WHERE i.company_id = ? AND i.status IN ('issued', 'partial', 'paid') AND (i.subtotal + i.fine_total) > 0
  AND NOT EXISTS (SELECT 1 FROM acc_postings p WHERE p.company_id = i.company_id AND p.source_type = 'invoice' AND p.source_id = i.id AND p.role = 'invoice' AND p.status = 'posted')
LIMIT 50
SQL, [$imsCompanyId]);
            foreach ($missingInvoices as $row) {
                $add('missing', "Invoice {$row->number} is not in the ledger.");
            }
            $missingPayments = DB::select(<<<'SQL'
SELECT x.id, x.number FROM payments x
WHERE x.company_id = ? AND x.status = 'posted'
  AND NOT EXISTS (SELECT 1 FROM acc_postings p WHERE p.company_id = x.company_id AND p.source_type = 'payment' AND p.source_id = x.id AND p.status = 'posted')
LIMIT 50
SQL, [$imsCompanyId]);
            foreach ($missingPayments as $row) {
                $add('missing', "Receipt {$row->number} is not in the ledger.");
            }
            $missingRefunds = DB::select(<<<'SQL'
SELECT x.id, x.number FROM refunds x
WHERE x.company_id = ? AND x.status = 'posted'
  AND NOT EXISTS (SELECT 1 FROM acc_postings p WHERE p.company_id = x.company_id AND p.source_type = 'refund' AND p.source_id = x.id AND p.status = 'posted')
LIMIT 50
SQL, [$imsCompanyId]);
            foreach ($missingRefunds as $row) {
                $add('missing', "Refund {$row->number} is not in the ledger.");
            }
            $stale = DB::select(<<<'SQL'
SELECT p.source_type, p.source_id FROM acc_postings p
LEFT JOIN invoices i ON p.source_type = 'invoice' AND i.id = p.source_id
LEFT JOIN payments y ON p.source_type = 'payment' AND y.id = p.source_id
LEFT JOIN refunds r ON p.source_type = 'refund' AND r.id = p.source_id
WHERE p.company_id = ? AND p.status = 'posted' AND COALESCE(i.status, y.status, r.status) = 'void'
GROUP BY p.source_type, p.source_id LIMIT 50
SQL, [$imsCompanyId]);
            foreach ($stale as $row) {
                $add('stale', "{$row->source_type} {$row->source_id} is void in IMS but still booked in the ledger.");
            }

            // 4. student ledger vs sub-ledger (only students that have a party)
            $parity = DB::select(<<<'SQL'
WITH ims AS (
    SELECT s.student_id,
        COALESCE((SELECT SUM(i.total) FROM invoices i WHERE i.company_id = s.company_id AND i.student_id = s.student_id AND i.status IN ('issued','partial','paid')), 0)
      - COALESCE((SELECT SUM(y.amount) FROM payments y WHERE y.company_id = s.company_id AND y.student_id = s.student_id AND y.status = 'posted'), 0)
      + COALESCE((SELECT SUM(r.amount) FROM refunds r JOIN payments y ON y.id = r.payment_id WHERE r.company_id = s.company_id AND y.student_id = s.student_id AND r.status = 'posted'), 0) AS net,
        s.accounting_party_id
    FROM acc_student_parties s WHERE s.company_id = ?
), led AS (
    SELECT ims.student_id, ims.net,
        COALESCE((SELECT SUM(CASE WHEN d.kind = 'invoice' THEN d.total ELSE -d.total END) FROM accounting_party_documents d WHERE d.party_id = ims.accounting_party_id AND d.status = 'posted' AND d.kind IN ('invoice','credit_note')), 0)
      - COALESCE((SELECT SUM(pp.amount) FROM accounting_party_payments pp WHERE pp.party_id = ims.accounting_party_id AND pp.status = 'posted' AND pp.kind = 'receipt'), 0) AS ledger
    FROM ims
)
SELECT student_id, net, ledger FROM led WHERE net <> ledger LIMIT 100
SQL, [$imsCompanyId]);
            $checks['students'] = (int) DB::table('acc_student_parties')->where('company_id', $imsCompanyId)->count();
            foreach ($parity as $row) {
                $add('parity', "Student {$row->student_id}: IMS balance {$row->net} but ledger balance {$row->ledger}.");
            }

            // 5. control accounts (GL) vs sub-ledger, per branch
            $control = DB::table('accounting_chart_of_accounts')->where('company_id', $company->id)->where('control_type', 'receivables')->pluck('id')->all();
            $gl = DB::table('accounting_journal_entry_lines as l')->join('accounting_journal_entries as je', 'je.id', '=', 'l.journal_entry_id')
                ->where('je.company_id', $company->id)->where('je.status', 'posted')->whereIn('l.chart_of_account_id', $control)
                ->groupBy('je.branch_id')->selectRaw('je.branch_id, SUM(l.base_debit) - SUM(l.base_credit) AS net')->pluck('net', 'branch_id');
            $docs = DB::table('accounting_party_documents')->where('company_id', $company->id)->where('status', 'posted')->whereIn('kind', ['invoice', 'credit_note'])
                ->groupBy('branch_id')->selectRaw("branch_id, SUM(CASE WHEN kind = 'invoice' THEN total ELSE -total END) AS net")->pluck('net', 'branch_id');
            $receipts = DB::table('accounting_party_payments')->where('company_id', $company->id)->where('status', 'posted')->where('kind', 'receipt')
                ->groupBy('branch_id')->selectRaw('branch_id, SUM(amount) AS net')->pluck('net', 'branch_id');
            foreach (collect($gl->keys())->merge($docs->keys())->merge($receipts->keys())->unique() as $branchId) {
                $ledger = Money::toCents((string) ($gl[$branchId] ?? 0));
                $sub = Money::toCents((string) ($docs[$branchId] ?? 0)) - Money::toCents((string) ($receipts[$branchId] ?? 0));

                if ($ledger !== $sub) {
                    $add('control', 'Branch #'.($branchId ?? 'none').': receivable control '.Money::fromCents($ledger).' but sub-ledger '.Money::fromCents($sub).'.');
                }
            }

            // 6. tamper check
            $chain = app(LedgerChainService::class)->verify((int) $company->id);
            $checks['sealed entries'] = $chain['checked'];
            foreach ($chain['problems'] as $problem) {
                $add('chain', $problem);
            }

            return ['checks' => $checks, 'problems' => $problems];
        });
    }
}
