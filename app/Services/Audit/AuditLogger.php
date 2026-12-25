<?php

namespace App\Services\Audit;

use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/**
 * Audit trail for sensitive actions (fee changes, voids, certificate revoke, permission/role/branch changes, logins).
 * Stored in spatie activity_log with company_id/branch_id and the client IP. Secrets are always masked.
 *
 *     app(AuditLogger::class)->log('fee_rate.changed', $rate, ['old' => 2500, 'new' => 3000]);
 */
class AuditLogger
{
    private const MASK = ['password', 'password_confirmation', 'current_password', 'token', 'secret', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'api_key',
        'api_secret', 'access_token', 'auth_token', 'recovery_codes', 'otp', 'webhook_secret'];

    public function __construct(private readonly CurrentTenant $tenant) {}

    public function log(string $event, ?Model $subject = null, array $properties = [], ?string $description = null, ?string $companyId = null): Activity
    {
        $user = $this->tenant->user();
        $companyId ??= $this->tenant->companyId() ?? ($subject?->getAttribute('company_id'));
        $branchId = $subject?->getAttribute('branch_id') ?? $this->tenant->branchId();

        $logger = activity('audit')->event($event)->withProperties($this->mask($properties));

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        if ($user !== null) {
            $logger->causedBy($user);
        }

        return $logger->tap(function (Activity $activity) use ($companyId, $branchId) {
            $activity->setAttribute('company_id', $companyId);
            $activity->setAttribute('branch_id', is_string($branchId) ? $branchId : null);
            $activity->setAttribute('ip_address', request()?->ip());
        })->log($description ?? $event);
    }

    private function mask(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::MASK, true)) {
                $data[$key] = '***';
            } elseif (is_array($value)) {
                $data[$key] = $this->mask($value);
            }
        }

        return $data;
    }
}
