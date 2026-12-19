<?php

namespace App\Services\Accounting;

use Alimarchal\LaravelChartOfAccounts\Exceptions\AccountingRuleViolation;
use Alimarchal\LaravelChartOfAccounts\Models\Branch as LedgerBranch;
use Alimarchal\LaravelChartOfAccounts\Models\Company as LedgerCompany;
use Alimarchal\LaravelChartOfAccounts\Support\CurrentBranch;
use Alimarchal\LaravelChartOfAccounts\Support\CurrentCompany;
use App\Exceptions\RuleViolation;
use App\Services\Accounting\Concerns\ManagesEntries;
use App\Services\Accounting\Concerns\PostsBilling;
use App\Services\Accounting\Concerns\PostsPayroll;
use App\Services\Accounting\Concerns\ProvisionsBooks;
use App\Services\Accounting\Concerns\ReadsLedger;
use App\Services\Accounting\Concerns\VerifiesBooks;
use Illuminate\Validation\ValidationException;

/**
 * The ONLY class of IMS that talks to alimarchal/laravel-chart-of-accounts (services, actions, reports, models, support classes).
 *
 * Every call runs inside CurrentCompany::runAs(<the institute's accounting company>) and, for anything branch-owned, with
 * CurrentBranch::set(<the IMS branch's accounting branch>): nothing ever depends on the package's own request/session resolution,
 * which is how branch A's data stays out of branch B's books. Books, branches, chart fixes, roles, periods and voucher series are
 * provisioned on first use (ProvisionsBooks), so a new institute or campus never needs a manual step.
 *
 * Package refusals (AccountingException, validation) are turned into App\Exceptions\RuleViolation (modal in the UI, 422 in JSON).
 */
class AccountingBridge
{
    use ManagesEntries, PostsBilling, PostsPayroll, ProvisionsBooks, ReadsLedger, VerifiesBooks;

    /** @var list<array{0: bool, 1: ?LedgerBranch}> saved CurrentBranch states for nested branch contexts */
    private array $branchStack = [];

    private ?LedgerBranch $activeBranch = null;

    private bool $hasActiveBranch = false;

    public function __construct(private readonly CurrentCompany $companies) {}

    /**
     * Run $fn in the institute's books (company only; branch = none selected = every branch of the company).
     *
     * @template T
     *
     * @param  callable(LedgerCompany): T  $fn
     * @return T
     */
    public function inCompany(string $imsCompanyId, callable $fn): mixed
    {
        $ledger = $this->ensureCompany($imsCompanyId);

        return $this->companies->runAs($ledger, fn () => $this->withBranch(null, fn () => $fn($ledger)));
    }

    /**
     * Run $fn in one IMS branch's books: company + working branch pinned.
     *
     * @template T
     *
     * @param  callable(LedgerBranch, LedgerCompany): T  $fn
     * @return T
     */
    public function inBranch(string $imsCompanyId, string $imsBranchId, callable $fn): mixed
    {
        $ledger = $this->ensureCompany($imsCompanyId);

        return $this->companies->runAs($ledger, function () use ($ledger, $imsCompanyId, $imsBranchId, $fn) {
            $branch = $this->ensureBranch($imsCompanyId, $imsBranchId);

            return $this->withBranch($branch, fn () => $fn($branch, $ledger));
        });
    }

    /**
     * Run a read in the scope of a screen: one branch, or (head office) every readable branch.
     *
     * @template T
     *
     * @param  callable(list<int>, LedgerCompany): T  $fn  receives the accounting branch ids of the scope
     * @return T
     */
    public function inScope(AccountingScope $scope, callable $fn): mixed
    {
        if ($scope->single() !== null) {
            return $this->inBranch($scope->companyId, $scope->single(), fn (LedgerBranch $b, LedgerCompany $c) => $fn([(int) $b->id], $c));
        }

        return $this->inCompany($scope->companyId, function (LedgerCompany $c) use ($scope, $fn) {
            $ids = array_map(fn (string $id) => (int) $this->ensureBranch($scope->companyId, $id)->id, $scope->branchIds);

            return $fn($ids, $c);
        });
    }

    /**
     * Pin the package's working branch (null = all branches of the company) for the duration of $fn; nests safely.
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    private function withBranch(?LedgerBranch $branch, callable $fn): mixed
    {
        $this->branchStack[] = [$this->hasActiveBranch, $this->activeBranch];
        $this->activeBranch = $branch;
        $this->hasActiveBranch = true;
        CurrentBranch::flush();
        CurrentBranch::set($branch);

        try {
            return $fn();
        } finally {
            [$this->hasActiveBranch, $this->activeBranch] = array_pop($this->branchStack);
            CurrentBranch::flush();

            if ($this->hasActiveBranch) {
                CurrentBranch::set($this->activeBranch);
            }
        }
    }

    /**
     * Call the package and translate its refusals into IMS rule violations.
     *
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    protected function guard(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (AccountingRuleViolation $e) {
            throw new RuleViolation('accounting_refused', $e->getMessage());
        } catch (ValidationException $e) {
            $first = collect($e->errors())->flatten()->first();

            throw new RuleViolation('accounting_invalid', (string) ($first ?: $e->getMessage()));
        }
    }
}
