<?php

namespace App\Console\Commands\Accounting;

use App\Models\Branch;
use App\Models\User;
use App\Services\Accounting\AccountingBridge;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Posts the existing invoices, receipts and refunds of an institute into its ledger (idempotent: re-running books nothing twice,
 * it only converges what changed). Used after installing the accounting module on an institute that already has billing data,
 * and for the demo data. --demo-users (local/testing only) adds accountant.<branch>@demo.test and manager.<branch>@demo.test logins.
 */
class BackfillCommand extends Command
{
    protected $signature = 'ims:accounting:backfill {--company= : IMS company uuid (default: every institute)} {--demo-users : Also create demo accountant / branch manager logins (local only)}';

    protected $description = 'Post existing invoices, receipts and refunds into the ledger (idempotent)';

    public function handle(AccountingBridge $bridge): int
    {
        $companies = DB::table('companies')->whereNull('deleted_at')->when($this->option('company'), fn ($q, $id) => $q->where('id', $id))->pluck('id');
        $errors = 0;

        foreach ($companies as $companyId) {
            $companyId = (string) $companyId;
            $bridge->provision($companyId);
            $counts = [];

            $sources = [
                'invoice' => DB::table('invoices')->where('company_id', $companyId)->where('status', '<>', 'scheduled')->orderBy('issue_date')->orderBy('id')->pluck('id'),
                'payment' => DB::table('payments')->where('company_id', $companyId)->orderBy('received_on')->orderBy('id')->pluck('id'),
                'refund' => DB::table('refunds')->where('company_id', $companyId)->orderBy('refunded_on')->orderBy('id')->pluck('id'),
            ];

            foreach ($sources as $type => $ids) {
                $bar = $this->output->createProgressBar($ids->count());
                $bar->setFormat(" {$type}s %current%/%max% [%bar%] %elapsed%");

                foreach ($ids as $id) {
                    try {
                        $result = match ($type) {
                            'invoice' => $bridge->syncInvoice($companyId, (string) $id),
                            'payment' => $bridge->syncPayment($companyId, (string) $id),
                            'refund' => $bridge->syncRefund($companyId, (string) $id),
                        };
                        $counts[$type][$result] = ($counts[$type][$result] ?? 0) + 1;
                    } catch (Throwable $e) {
                        $errors++;
                        $counts[$type]['failed'] = ($counts[$type]['failed'] ?? 0) + 1;
                        $this->newLine();
                        $this->warn("{$type} {$id}: ".$e->getMessage());
                    }

                    $bar->advance();
                }

                $bar->finish();
                $this->newLine();
            }

            foreach ($counts as $type => $byResult) {
                $this->line("  {$type}: ".collect($byResult)->map(fn ($n, $r) => "{$n} {$r}")->implode(', '));
            }

            if ($this->option('demo-users') && app()->environment('local', 'testing')) {
                $this->demoUsers($companyId);
                $this->demoExpenses($bridge, $companyId);
            }
        }

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** Six months of typical running costs and bank deposits per branch (local demo only; fixed keys = idempotent). */
    private function demoExpenses(AccountingBridge $bridge, string $companyId): void
    {
        $branches = app(CurrentTenant::class)->withoutTenancy(fn () => Branch::query()->where('company_id', $companyId)->orderByDesc('is_main')->get());
        $n = 0;

        foreach ($branches as $i => $branch) {
            $scale = $i === 0 ? 1.0 : 0.6;
            for ($m = 5; $m >= 0; $m--) {
                $month = now()->subMonthsNoOverflow($m)->startOfMonth();
                $rows = [
                    ['out', 'rent', 45000, 'bank', 5, 'Building rent'], ['out', 'salaries', 160000, 'bank', 1, 'Staff salaries'],
                    ['out', 'electricity', 9000 + 700 * $m, 'cash', 12, 'Electricity bill'], ['out', 'internet', 3500, 'bank', 10, 'Internet (fibre)'],
                    ['out', 'teacher_share', 18000, 'cash', 3, 'Visiting teacher share'], ['out', 'stationery', 2500 + 300 * $m, 'cash', 8, 'Stationery and printing'],
                    ['out', 'marketing', 6000, 'bank', 15, 'Facebook ads'], ['in', 'exam', 4000, 'cash', 20, 'Board exam registration'],
                    ['transfer', 'cash_to_bank', 150000, null, 25, 'Cash deposited in bank'],
                ];
                foreach ($rows as [$kind, $what, $amount, $method, $day, $text]) {
                    $date = $month->setDay($day);
                    if ($date->isFuture()) {
                        continue;
                    }
                    $data = ['amount' => (string) round($amount * $scale), 'date' => $date->toDateString(), 'description' => $text,
                        'idempotency_key' => "demo:{$branch->code}:{$date->format('Y-m')}:{$what}", 'reference' => null];
                    match ($kind) {
                        'out' => $bridge->moneyOut($branch, $data + ['category' => $what, 'method' => $method]),
                        'in' => $bridge->moneyIn($branch, $data + ['category' => $what, 'method' => $method]),
                        default => $bridge->transfer($branch, $data + ['direction' => $what]),
                    };
                    $n++;
                }
            }
        }

        $this->line("  demo vouchers: {$n}");
    }

    private function demoUsers(string $companyId): void
    {
        app(CurrentTenant::class)->withoutTenancy(function () use ($companyId): void {
            foreach (DB::table('branches')->where('company_id', $companyId)->whereNull('deleted_at')->get(['id', 'code']) as $branch) {
                foreach (['accountant' => 'Accountant', 'branch_manager' => 'Manager'] as $role => $label) {
                    $email = ($role === 'accountant' ? 'accountant.' : 'manager.').strtolower($branch->code).'@demo.test';
                    $user = User::withTrashed()->where('email', $email)->first() ?? new User;
                    $user->forceFill(['name' => "{$label} {$branch->code}", 'email' => $email, 'password' => $user->exists ? $user->password : Hash::make('password'),
                        'company_id' => $companyId, 'default_branch_id' => $branch->id, 'is_active' => true, 'account_type' => 'staff', 'locale' => 'en',
                        'email_verified_at' => now(), 'password_changed_at' => now()])->save();
                    $user->grantBranches([$branch->id]);
                    $user->syncRoles([$role]);
                    $this->line("  demo login: {$email} / password ({$role})");
                }
            }
        });
    }
}
