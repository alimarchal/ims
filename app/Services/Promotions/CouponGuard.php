<?php

namespace App\Services\Promotions;

use App\Exceptions\RuleViolation;
use App\Models\Fee\EnrollmentDiscount;
use App\Models\Promotions\Coupon;
use App\Models\Promotions\CouponRedemption;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The bridge between the billing wizard and promotions (called from ScheduleGenerator::schemes, the only billing hook).
 *
 * resolve(): a typed / scanned coupon code that belongs to an offer is turned into that offer's discount scheme id and every
 * promotion rule is checked (void, expiry, branch/programme/course scope, who it was issued to, caps, one per student, stacking).
 * Billing then applies its own rules (dates, approval, scheme cap) to the scheme. With $lock = true (real enrolment) the coupon
 * row is locked, so two cashiers cannot both take the last use, and the redemption is written when billing creates the
 * enrolment discount (in the same transaction, so a failed enrolment leaves no redemption).
 */
final class CouponGuard
{
    /** @var array{coupon: string, offer: string, scheme: string, student: string, branch: string}|null */
    private static ?array $pending = null;

    /** The event dispatcher the model listener was registered on (a new application instance, e.g. in tests, needs it again). */
    private static ?\WeakReference $hookedOn = null;

    /** @param array<string, mixed> $in ScheduleGenerator input @return ?string discount scheme id to add, null = not a promotions coupon */
    public static function resolve(array $in, CarbonImmutable $on, bool $lock): ?string
    {
        self::$pending = null;
        $code = CouponCodes::normalize($in['coupon_code'] ?? null);
        if ($code === '') {
            return null;
        }

        $query = Coupon::query()->with('offer')->where('code', $code);
        if ($lock) {
            $query->lockForUpdate();
        }
        /** @var ?Coupon $coupon */
        $coupon = $query->first();
        if ($coupon === null) {
            return null;
        }
        $offer = $coupon->offer;
        if ($offer === null) {
            throw new RuleViolation('coupon_invalid', __('Coupon ":code" does not exist.', ['code' => $code]));
        }

        $scheme = DB::table('discount_schemes')->where('id', $offer->discount_scheme_id)->forCompany()->first(['id', 'valid_to']);
        $branchId = $in['branch_id'] ?? app(CurrentTenant::class)->branchId();
        $studentId = $in['student_id'] ?? null;
        $exclude = $in['exclude_enrollment_id'] ?? null;

        if (! empty($in['skip_discount_checks'])) {
            return $offer->discount_scheme_id;
        }

        if ($coupon->is_void || $offer->is_paused) {
            throw new RuleViolation('coupon_inactive', __('Coupon ":code" is not active.', ['code' => $code]));
        }
        $last = CouponService::lastDay($coupon, $scheme?->valid_to);
        if ($last !== null && $last->toDateString() < $on->toDateString()) {
            throw new RuleViolation('coupon_expired', __('Coupon ":code" expired on :date.', ['code' => $code, 'date' => $last->format('d-M-Y')]));
        }

        self::assertScope($offer->id, $in, $branchId);
        self::assertRecipient($coupon, $studentId);

        $cap = $coupon->kind === 'shared' ? $coupon->max_uses : 1;
        if ($cap !== null) {
            $used = CouponRedemption::query()->where('coupon_id', $coupon->id)->when($exclude, fn ($q, $id) => $q->where('enrollment_id', '<>', $id))->count();
            if ($used >= $cap) {
                throw new RuleViolation('coupon_exhausted', __('Coupon ":code" has already been used the maximum number of times.', ['code' => $code]));
            }
        }

        if ($offer->one_per_student && $studentId !== null) {
            $had = CouponRedemption::query()->where('offer_id', $offer->id)->where('student_id', $studentId)
                ->when($exclude, fn ($q, $id) => $q->where('enrollment_id', '<>', $id))->exists();
            if ($had) {
                throw new RuleViolation('coupon_used_by_student', __('This student has already used this offer. It can be used once per student.'));
            }
        }

        $others = array_values(array_diff(array_filter((array) ($in['discount_scheme_ids'] ?? [])), [$offer->discount_scheme_id]));
        if (! $offer->stackable && $others !== []) {
            throw new RuleViolation('coupon_not_stackable', __('This offer cannot be combined with another discount. Remove the other discount or the coupon.'));
        }

        if ($lock && $studentId !== null && $branchId !== null) {
            self::hook();
            self::$pending = ['coupon' => $coupon->id, 'offer' => $offer->id, 'scheme' => $offer->discount_scheme_id, 'student' => (string) $studentId, 'branch' => (string) $branchId];
        }

        return $offer->discount_scheme_id;
    }

    /** @param array<string, mixed> $in */
    private static function assertScope(string $offerId, array $in, ?string $branchId): void
    {
        $branches = DB::table('offer_branches')->where('offer_id', $offerId)->forCompany()->pluck('branch_id')->all();
        if ($branches !== [] && ($branchId === null || ! in_array($branchId, $branches, true))) {
            throw new RuleViolation('coupon_branch', __('This coupon is not valid at this branch.'));
        }

        $programs = DB::table('offer_programs')->where('offer_id', $offerId)->forCompany()->pluck('program_id')->all();
        $programId = $in['program_id'] ?? null;
        if ($programs !== [] && ! in_array($programId, $programs, true)) {
            throw new RuleViolation('coupon_program', __('This coupon is not valid for the chosen program.'));
        }

        $courses = DB::table('offer_courses')->where('offer_id', $offerId)->forCompany()->pluck('course_id')->all();
        if ($courses !== []) {
            $q = DB::table('program_courses')->where('program_id', $programId)->forCompany()->whereIn('course_id', $courses);
            if (! empty($in['course_ids'])) {
                $q->whereIn('course_id', (array) $in['course_ids']);
            }
            if (! $q->exists()) {
                throw new RuleViolation('coupon_course', __('This coupon is not valid for the courses of this program.'));
            }
        }
    }

    private static function assertRecipient(Coupon $coupon, mixed $studentId): void
    {
        if ($coupon->kind !== 'personal' || $studentId === null) {
            return;
        }
        $ok = match ($coupon->recipient_type) {
            'student' => $coupon->recipient_id === $studentId,
            'lead' => DB::table('leads')->where('id', $coupon->recipient_id)->where('student_id', $studentId)->forCompany()->exists(),
            default => false,
        };
        if (! $ok) {
            throw new RuleViolation('coupon_not_yours', __('This coupon was issued to another person.'));
        }
    }

    /** Writes the redemption when billing stores the enrolment discount of the coupon's scheme (same transaction). */
    private static function hook(): void
    {
        $dispatcher = EnrollmentDiscount::getEventDispatcher();
        if (self::$hookedOn?->get() === $dispatcher && $dispatcher !== null) {
            return;
        }
        self::$hookedOn = $dispatcher !== null ? \WeakReference::create($dispatcher) : null;
        EnrollmentDiscount::created(function (EnrollmentDiscount $ed): void {
            $p = self::$pending;
            if ($p === null || $p['scheme'] !== $ed->discount_scheme_id) {
                return;
            }
            self::$pending = null;
            $studentId = DB::table('enrollments')->where('id', $ed->enrollment_id)->forCompany()->value('student_id');
            if ($studentId !== $p['student']) {
                return;
            }
            $r = new CouponRedemption;
            $r->forceFill([
                'coupon_id' => $p['coupon'], 'offer_id' => $p['offer'], 'student_id' => $studentId, 'branch_id' => $p['branch'],
                'enrollment_id' => $ed->enrollment_id, 'enrollment_discount_id' => $ed->id, 'redeemed_at' => now(),
            ])->save();
        });
    }
}
