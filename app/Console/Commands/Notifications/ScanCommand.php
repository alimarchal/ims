<?php

namespace App\Console\Commands\Notifications;

use App\Models\Branch;
use App\Models\Company;
use App\Notifications\ImsNotification;
use App\Services\Enrollment\CapacityService;
use App\Services\Notifications\Notifier;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Periodic checks that have no domain event: failed message deliveries, overdue invoices, almost-full class slots, fee revisions
 * applied. Every alert carries a dedupe key (branch + day / revision id), so running it hourly never repeats an alert.
 */
class ScanCommand extends Command
{
    protected $signature = 'ims:notifications:scan';

    protected $description = 'Create in-app alerts: failed messages, overdue invoices, low seat capacity, applied fee revisions.';

    public function handle(Notifier $notifier, CurrentTenant $tenant): int
    {
        $created = 0;

        $companies = $tenant->withoutTenancy(fn () => Company::query()->where('is_active', true)->get());

        foreach ($companies as $company) {
            $branches = $tenant->withoutTenancy(fn () => Branch::query()->where('company_id', $company->id)->where('is_active', true)->get());

            foreach ($branches as $branch) {
                $created += $this->guard(fn () => $this->failedMessages($notifier, $company->id, $branch->id));
                $created += $this->guard(fn () => $this->overdue($notifier, $company->id, $branch->id));
                $created += $this->guard(fn () => $this->lowSeats($notifier, $tenant, $company->id, $branch->id));
            }

            $created += $this->guard(fn () => $this->feeRevisions($notifier, $company->id));
        }

        $this->info("Notification scan done ({$created} deliveries).");

        return self::SUCCESS;
    }

    private function guard(callable $fn): int
    {
        try {
            return (int) $fn();
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    private function failedMessages(Notifier $n, string $companyId, string $branchId): int
    {
        $count = DB::table('message_outbox')->forCompany($companyId)->where('branch_id', $branchId)->where('status', 'failed')->where('updated_at', '>=', now()->subDay())->count();

        if ($count === 0) {
            return 0;
        }

        return $n->toPermission('messages.view', $companyId, $branchId, new ImsNotification('error', ['en' => 'Messages failed to send', 'ur' => 'پیغامات نہیں بھیجے جا سکے'],
            ['en' => "{$count} message(s) failed in the last 24 hours. Open the outbox to retry or fix the number.", 'ur' => "پچھلے ۲۴ گھنٹوں میں {$count} پیغامات ناکام ہوئے۔ آؤٹ باکس دیکھیں۔"],
            '/messages?filter[status]=failed', 'messages', $companyId, $branchId, "msg_failed:{$branchId}:".now()->toDateString()));
    }

    private function overdue(Notifier $n, string $companyId, string $branchId): int
    {
        $row = DB::table('invoices')->forCompany($companyId)->where('branch_id', $branchId)->whereIn('status', ['issued', 'partial'])->where('due_date', '<', now()->toDateString())
            ->selectRaw('count(*) as c, coalesce(sum(balance), 0) as b')->first();

        if ($row === null || (int) $row->c === 0) {
            return 0;
        }

        $amount = 'Rs '.number_format((float) $row->b);

        return $n->toPermission('cashbook.close', $companyId, $branchId, new ImsNotification('warning', ['en' => 'Overdue fees', 'ur' => 'واجب الادا فیس'],
            ['en' => "{$row->c} invoices are overdue, {$amount} outstanding.", 'ur' => "{$row->c} انوائس کی مدت گزر چکی ہے، {$amount} باقی ہیں۔"],
            '/billing/defaulters', 'invoices', $companyId, $branchId, "overdue:{$branchId}:".now()->toDateString()));
    }

    private function lowSeats(Notifier $n, CurrentTenant $tenant, string $companyId, string $branchId): int
    {
        $limit = (int) config('notifications.low_seats', 2);
        $low = $tenant->runAs($companyId, $branchId, function () use ($branchId, $limit): int {
            $count = 0;
            foreach (app(CapacityService::class)->seatMap($branchId, now()->toDateString(), now()->addDays(14)->toDateString()) as $room) {
                foreach ($room['slots'] as $slot) {
                    $count += $room['capacity'] > 0 && $slot['free'] <= $limit ? 1 : 0;
                }
            }

            return $count;
        });

        if ($low === 0) {
            return 0;
        }

        return $n->toPermission('enrollments.create', $companyId, $branchId, new ImsNotification('warning', ['en' => 'Seats almost full', 'ur' => 'نشستیں تقریباً بھر چکی ہیں'],
            ['en' => "{$low} class slot(s) have {$limit} seats or fewer left in the next 14 days.", 'ur' => "اگلے ۱۴ دنوں میں {$low} کلاس سلاٹس میں {$limit} یا کم نشستیں باقی ہیں۔"],
            '/enrollments', 'schedule', $companyId, $branchId, "low_seats:{$branchId}:".now()->format('o-W')));
    }

    private function feeRevisions(Notifier $n, string $companyId): int
    {
        $sent = 0;

        foreach (DB::table('fee_revisions')->forCompany($companyId)->where('status', 'applied')->where('applied_at', '>=', now()->subDays(2))->get(['id', 'title']) as $rev) {
            $sent += $n->toPermission('fees.view', $companyId, null, new ImsNotification('info', ['en' => 'Fee revision applied', 'ur' => 'فیس میں ترمیم لاگو ہو گئی'],
                ['en' => "\"{$rev->title}\" is now in effect.", 'ur' => "\"{$rev->title}\" اب نافذ ہے۔"], '/fees/revisions', 'fees', $companyId, null, 'fee_revision:'.$rev->id));
        }

        return $sent;
    }
}
