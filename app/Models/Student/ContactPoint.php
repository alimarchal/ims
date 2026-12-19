<?php

namespace App\Models\Student;

use App\Enums\ContactKind;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Lookup\PhoneNetwork;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phone / e-mail of a student, guardian or user (exactly one owner column set). `value` is canonical:
 * E.164 for phones (+923001234567), lower-case e-mail. Use normalizePhone() before saving.
 *
 * Table `contact_points`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class ContactPoint extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'contact_points';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'kind',
        'value',
        'phone_network_id',
        'label',
        'is_primary',
        'sms_opt_in',
        'whatsapp_opt_in',
        'email_opt_in',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'kind' => ContactKind::class,
            'is_primary' => 'boolean',
            'sms_opt_in' => 'boolean',
            'whatsapp_opt_in' => 'boolean',
            'email_opt_in' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function phoneNetwork(): BelongsTo
    {
        return $this->belongsTo(PhoneNetwork::class);
    }

    /** Pakistani numbers to E.164: 0300-1234567 / 3001234567 / 923001234567 / +92 300 1234567 -> +923001234567. */
    public static function normalizePhone(string $raw, string $countryCode = '92'): string
    {
        $digits = preg_replace('/\D+/', '', $raw);

        if (str_starts_with($raw, '+')) {
            return '+'.$digits;
        }

        if (str_starts_with($digits, '00')) {
            return '+'.substr($digits, 2);
        }

        if (str_starts_with($digits, '0')) {
            return '+'.$countryCode.substr($digits, 1);
        }

        if (str_starts_with($digits, $countryCode) && strlen($digits) > 10) {
            return '+'.$digits;
        }

        return '+'.$countryCode.$digits;
    }

    /** National display form: +923001234567 -> 0300-1234567. */
    public function display(): string
    {
        if ($this->kind !== ContactKind::Email && str_starts_with($this->value, '+92') && strlen($this->value) === 13) {
            return '0'.substr($this->value, 3, 3).'-'.substr($this->value, 6);
        }

        return $this->value;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeWhatsapp(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('whatsapp_opt_in', true);
    }
}
