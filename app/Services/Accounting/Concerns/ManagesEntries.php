<?php

namespace App\Services\Accounting\Concerns;

use Alimarchal\LaravelChartOfAccounts\Models\Branch as LedgerBranch;
use Alimarchal\LaravelChartOfAccounts\Models\ChartOfAccount;
use Alimarchal\LaravelChartOfAccounts\Models\JournalEntry;
use Alimarchal\LaravelChartOfAccounts\Services\AttachmentService;
use Alimarchal\LaravelChartOfAccounts\Services\JournalEntryService;
use Alimarchal\LaravelChartOfAccounts\Support\Money;
use App\Exceptions\RuleViolation;
use App\Models\Branch;
use App\Services\Accounting\AccountingScope;
use App\Services\Accounting\ChartMap;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Accountant entries: Money In, Money Out, cash <-> bank transfers (bank deposits), journal vouchers, reversals.
 * Always booked to ONE IMS branch (checked by the controller through AccountingScope) with that branch's voucher series;
 * idempotency_key (a uuid the form generates once) makes a double submit return the same voucher instead of a second one.
 */
trait ManagesEntries
{
    /**
     * @param  array{category: string, amount: string, date: string, method: string, description: string, reference?: ?string, idempotency_key: string}  $data
     */
    public function moneyIn(Branch $branch, array $data, ?UploadedFile $file = null): string
    {
        return $this->simpleEntry($branch, $data, $file, 'in');
    }

    /** @param array{category: string, amount: string, date: string, method: string, description: string, reference?: ?string, idempotency_key: string} $data */
    public function moneyOut(Branch $branch, array $data, ?UploadedFile $file = null): string
    {
        return $this->simpleEntry($branch, $data, $file, 'out');
    }

    /** @param array{direction: string, amount: string, date: string, description?: ?string, reference?: ?string, idempotency_key: string} $data */
    public function transfer(Branch $branch, array $data, ?UploadedFile $file = null): string
    {
        return $this->inBranch($branch->company_id, $branch->id, fn (LedgerBranch $ledger) => $this->guard(function () use ($ledger, $data, $file): string {
            $cash = $this->roleAccount('cash');
            $bank = $this->roleAccount('bank');
            [$debit, $credit] = $data['direction'] === 'bank_to_cash' ? [$cash, $bank] : [$bank, $cash];
            $label = $data['direction'] === 'bank_to_cash' ? 'Cash withdrawn from bank' : 'Cash deposited in bank';

            return $this->book($ledger, 'JV', $data, $file, $data['description'] ?: $label, [
                ['chart_of_account_id' => $debit->id, 'debit' => $data['amount'], 'description' => $label],
                ['chart_of_account_id' => $credit->id, 'credit' => $data['amount'], 'description' => $label],
            ]);
        }));
    }

    /**
     * @param  array{date: string, description: string, reference?: ?string, idempotency_key: string, lines: list<array{account: string, debit?: ?string, credit?: ?string, description?: ?string}>}  $data
     */
    public function journal(Branch $branch, array $data, ?UploadedFile $file = null): string
    {
        return $this->inBranch($branch->company_id, $branch->id, fn (LedgerBranch $ledger) => $this->guard(function () use ($ledger, $data, $file): string {
            $accounts = ChartOfAccount::query()->whereIn('account_code', array_column($data['lines'], 'account'))->get()->keyBy('account_code');
            $lines = [];
            $debits = 0;
            $credits = 0;

            foreach ($data['lines'] as $i => $line) {
                $account = $accounts->get($line['account']);

                if ($account === null || $account->is_group || ! $account->is_active || $account->control_type !== null) {
                    throw new RuleViolation('accounting_account', __('Line :n: choose an active posting account (not a group or control account).', ['n' => $i + 1]));
                }

                $debit = Money::toCents((string) (($line['debit'] ?? null) ?: '0'));
                $credit = Money::toCents((string) (($line['credit'] ?? null) ?: '0'));

                if (($debit > 0) === ($credit > 0)) {
                    throw new RuleViolation('accounting_line_side', __('Line :n: enter either a debit or a credit amount.', ['n' => $i + 1]));
                }

                $debits += $debit;
                $credits += $credit;
                $lines[] = ['chart_of_account_id' => $account->id, 'debit' => Money::fromCents($debit), 'credit' => Money::fromCents($credit), 'description' => $line['description'] ?? null];
            }

            if ($debits !== $credits) {
                throw new RuleViolation('accounting_unbalanced', __('Debits (:d) and credits (:c) must be equal.', ['d' => Money::fromCents($debits), 'c' => Money::fromCents($credits)]));
            }

            return $this->book($ledger, 'JV', $data, $file, $data['description'], $lines);
        }));
    }

    /** Reverse a manual voucher of the scope (fee documents are reversed by voiding them in billing). Returns the reversal's number. */
    public function reverse(AccountingScope $scope, string $number, string $reason): string
    {
        return $this->inScope($scope, fn (array $branchIds) => $this->guard(function () use ($scope, $branchIds, $number, $reason): string {
            $entry = $this->findVoucher($scope, $branchIds, $number);

            if (! str_starts_with((string) $entry->idempotency_key, 'ims:') || $entry->is_closing_entry) {
                throw new RuleViolation('accounting_not_manual', __('Fee invoices and receipts are corrected in Billing (void or refund), not here.'));
            }

            if ($entry->reversed_by_entry_id !== null || $entry->reverses_entry_id !== null) {
                throw new RuleViolation('accounting_already_reversed', __('This voucher is already reversed.'));
            }

            $date = max(now()->toDateString(), $entry->entry_date->toDateString());
            $this->ensurePeriodFor($date);
            $reversal = app(JournalEntryService::class)->reverse($entry, 'Reversal of '.$number.': '.$reason, $date);
            app(AuditLogger::class)->log('accounting.voucher_reversed', null, ['voucher' => $number, 'reversal' => $reversal->voucher_number, 'reason' => $reason]);

            return (string) $reversal->voucher_number;
        }));
    }

    /** @param array<string, mixed> $data */
    private function simpleEntry(Branch $branch, array $data, ?UploadedFile $file, string $direction): string
    {
        return $this->inBranch($branch->company_id, $branch->id, fn (LedgerBranch $ledger) => $this->guard(function () use ($ledger, $data, $file, $direction): string {
            $map = $direction === 'in' ? ChartMap::MONEY_IN : ChartMap::MONEY_OUT;
            $category = $this->roleAccount($map[$data['category']] ?? throw new RuleViolation('accounting_category', __('Choose a category.')));
            $money = $this->roleAccount($data['method'] === 'bank' ? 'bank' : 'cash');
            $type = ($data['method'] === 'bank' ? 'B' : 'C').($direction === 'in' ? 'RV' : 'PV');
            $lines = $direction === 'in'
                ? [['chart_of_account_id' => $money->id, 'debit' => $data['amount'], 'description' => $data['description']], ['chart_of_account_id' => $category->id, 'credit' => $data['amount'], 'description' => $data['description']]]
                : [['chart_of_account_id' => $category->id, 'debit' => $data['amount'], 'description' => $data['description']], ['chart_of_account_id' => $money->id, 'credit' => $data['amount'], 'description' => $data['description']]];

            return $this->book($ledger, $type, $data, $file, $data['description'], $lines);
        }));
    }

    /**
     * Post one balanced entry in the branch's voucher series (idempotent on the form's key). Inside inBranch + guard.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    private function book(LedgerBranch $ledger, string $voucher, array $data, ?UploadedFile $file, string $description, array $lines): string
    {
        $key = 'ims:'.$data['idempotency_key'];
        $existing = JournalEntry::query()->where('idempotency_key', $key)->first();

        if ($existing !== null) {
            if ((int) $existing->branch_id !== (int) $ledger->id) {
                throw new RuleViolation('accounting_duplicate', __('This form was already submitted.'));
            }

            return (string) $existing->voucher_number;
        }

        $this->ensurePeriodFor($data['date']);

        try {
            $entry = DB::transaction(function () use ($ledger, $voucher, $data, $file, $description, $lines, $key): JournalEntry {
                $entry = app(JournalEntryService::class)->create([
                    'branch_id' => $ledger->id,
                    'voucher_type_id' => $this->voucherTypeId($voucher, $ledger),
                    'entry_date' => $data['date'],
                    'reference' => ($data['reference'] ?? null) ?: null,
                    'description' => mb_substr($description, 0, 1000),
                    'idempotency_key' => $key,
                    'lines' => $lines,
                    'auto_post' => true,
                ]);

                if ($file !== null) {
                    app(AttachmentService::class)->attach($entry, $file, null);
                }

                return $entry;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return (string) JournalEntry::query()->where('idempotency_key', $key)->value('voucher_number');
        }

        app(AuditLogger::class)->log('accounting.voucher_posted', null, ['voucher' => $entry->voucher_number, 'amount' => collect($lines)->sum(fn ($l) => (float) ($l['debit'] ?? 0))]);

        return (string) $entry->voucher_number;
    }
}
