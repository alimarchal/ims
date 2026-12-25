<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Notifications\ImsNotification;
use App\Support\Database\Concurrency;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Finds recipients (permission + branch access, same company) and sends ImsNotifications. Never throws into the caller's flow when used via safely(). */
class Notifier
{
    /** @param iterable<User> $users */
    public function toUsers(iterable $users, ImsNotification $notification): int
    {
        $list = collect($users)->values();

        if ($list->isEmpty()) {
            return 0;
        }

        Notification::send($list, $notification);

        return $list->count();
    }

    /** Everyone of the company who holds `$permission` and may work in `$branchId` (NULL branch = every active user with the permission); the acting user is left out by default. */
    public function toPermission(string $permission, string $companyId, ?string $branchId, ImsNotification $notification, bool $excludeActor = true): int
    {
        $actor = $excludeActor ? auth()->id() : null; // the person who just did it already saw the toast: no echo

        return $this->toUsers($this->recipients($permission, $companyId, $branchId)->reject(fn (User $u) => $actor !== null && $u->id === $actor), $notification);
    }

    /** @return Collection<int, User> */
    public function recipients(string $permission, string $companyId, ?string $branchId): Collection
    {
        $users = User::query()->forCompany($companyId)->where('is_active', true)->get();
        $allBranches = [];

        if ($branchId !== null) {
            $assigned = DB::table('branch_user')->where('company_id', $companyId)->where('branch_id', $branchId)->pluck('user_id')->all();
            $allBranches = $users->filter(fn (User $u) => $this->hasPermission($u, 'branches.view_all'))->pluck('id')->all();
            $users = $users->filter(fn (User $u) => in_array($u->id, $assigned, true) || in_array($u->id, $allBranches, true));
        }

        return $users->filter(fn (User $u) => $this->hasPermission($u, $permission))->values();
    }

    /** Query of ONE user's inbox: own rows only, own company only (a foreign id is simply not found). */
    public function inbox(User $user): Builder
    {
        $q = DB::table('notifications')->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', (string) $user->getKey());

        return $user->company_id === null ? $q->whereNull('company_id') : $q->where('company_id', $user->company_id);
    }

    /** Run a listener body so a notification problem can never break the business flow that raised the event. */
    public static function safely(callable $callback): void
    {
        try {
            // inside a business transaction a savepoint keeps a refused statement from spoiling the rest of it
            DB::transactionLevel() > 0 ? DB::transaction(fn () => $callback()) : $callback();
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0 && Concurrency::caused($e)) {
                throw $e;   // the database gave up the whole transaction
            }
            report($e);
        }
    }

    private function hasPermission(User $user, string $permission): bool
    {
        try {
            return $user->hasPermissionTo($permission);
        } catch (\Throwable) {
            return false;
        }
    }
}
