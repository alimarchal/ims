<?php

namespace App\Services\Enrollment;

use App\Exceptions\RuleViolation;
use App\Services\Billing\BillingSettings;
use App\Services\Billing\Money;

/**
 * A discount typed at the desk (no scheme, no coupon): a percentage of every fee line, or a flat amount in rupees that comes off
 * every course run ('course') or once over the whole fee plan ('plan').
 *
 * HOW IT COMBINES WITH SCHEMES (same rule as between schemes: the most favourable one wins per fee line, nothing stacks):
 *  - each line takes either its best scheme or its share of the manual discount, whichever is larger;
 *  - a flat amount is spread over the lines in proportion to their fee (largest remainder, so not a paisa is lost; whole rupees stay
 *    whole). Lines where a scheme gives more keep the scheme and the full flat amount is spread over the others, so a promised
 *    "Rs 500 off" stays Rs 500 as long as those fees are at least that large;
 *  - no line goes below zero and fines are never discounted.
 *
 * Settings: billing.manual_discount_enabled and billing.manual_discount_max_percent (of the fees it is meant for).
 */
final class ManualDiscount
{
    private function __construct(
        public readonly string $type,
        public readonly string $value,
        public readonly string $scope,
        public readonly ?string $note,
    ) {}

    /**
     * @param  array<string, mixed>|null  $in  {type: percent|flat, value, scope: course|plan, note?}
     * @param  bool  $trusted  carried over from an existing enrolment (branch transfer): the switch and the cap were checked then
     */
    public static function from(?array $in, BillingSettings $settings, bool $trusted = false): ?self
    {
        if ($in === null || ! Money::positive($in['value'] ?? null)) {
            return null;
        }
        $percent = $in['type'] === 'percent';
        if (! $trusted) {
            if (! $settings->manualDiscountEnabled()) {
                throw new RuleViolation('manual_discount_disabled', __('Manual discounts are switched off in the settings.'));
            }
            if ($percent && Money::cmp($in['value'], $settings->manualDiscountMaxPercent()) > 0) {
                self::overCap($settings);
            }
        }
        if ($percent && Money::cmp($in['value'], 100) > 0) {
            throw new RuleViolation('manual_discount_over_cap', __('A discount cannot be more than 100%.'));
        }

        return new self($percent ? 'percent' : 'flat', Money::norm($in['value']), $percent ? 'plan' : ($in['scope'] ?? 'plan'),
            trim((string) ($in['note'] ?? '')) ?: null);
    }

    /**
     * Put the discount on the plan's invoice lines. A line it wins gets discount_scheme_id null and manual_discount true.
     *
     * @param  list<array<string, mixed>>  $invoices
     * @return list<array<string, mixed>>
     */
    public function apply(array $invoices, ?BillingSettings $cap = null): array
    {
        // eligible lines: "invoice|line" => gross and scheme discount in paisa, grouped by what one amount is spread over
        $groups = [];
        foreach ($invoices as $i => $inv) {
            foreach ($inv['lines'] as $j => $l) {
                $gross = Money::cents(Money::mul($l['unit_amount'], (int) $l['qty']));
                if ($l['fee_kind'] === 'fine' || $gross <= 0 || ($this->scope === 'course' && $l['item_sequence'] === null)) {
                    continue;
                }
                $groups[$this->scope === 'course' ? 'c'.$l['item_sequence'] : 'plan']["{$i}|{$j}"] = ['gross' => $gross, 'scheme' => Money::cents($l['discount_amount'])];
            }
        }

        $won = [];
        $base = 0;
        foreach ($groups as $lines) {
            $base += array_sum(array_column($lines, 'gross'));
            $won += $this->type === 'percent'
                ? array_filter(array_map(fn ($l) => Money::cents(Money::percent(Money::fmt($l['gross']), $this->value)), $lines), fn ($c, $k) => $c > $lines[$k]['scheme'], ARRAY_FILTER_USE_BOTH)
                : $this->spread($lines);
        }

        if ($cap !== null && $this->type === 'flat' && array_sum($won) > Money::cents(Money::percent(Money::fmt($base), $cap->manualDiscountMaxPercent()))) {
            self::overCap($cap);
        }

        foreach ($won as $key => $cents) {
            [$i, $j] = array_map('intval', explode('|', $key));
            $l = &$invoices[$i]['lines'][$j];
            $l['discount_amount'] = Money::fmt($cents);
            $l['amount'] = Money::sub(Money::mul($l['unit_amount'], (int) $l['qty']), $l['discount_amount']);
            $l['discount_scheme_id'] = null;
            $l['manual_discount'] = true;
            unset($l);
        }

        return $invoices;
    }

    /**
     * Share of the flat amount per line; lines where the scheme is at least as good drop out and the rest carry the full amount.
     *
     * @param  array<string, array{gross: int, scheme: int}>  $lines
     * @return array<string, int>
     */
    private function spread(array $lines): array
    {
        while ($lines !== []) {
            $shares = self::proportional(Money::cents($this->value), array_map(fn ($l) => $l['gross'], $lines));
            $keep = array_filter($lines, fn ($l, $k) => $shares[$k] > $l['scheme'], ARRAY_FILTER_USE_BOTH);
            if (count($keep) === count($lines)) {
                return $shares;
            }
            $lines = $keep;
        }

        return [];
    }

    /**
     * Split $total over $weights by the largest remainder method, capped at the weights themselves.
     *
     * @param  array<string, int>  $weights
     * @return array<string, int>
     */
    public static function proportional(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        $total = min($total, $sum);
        // whole rupees in, whole rupees out: nobody pays 333.33 at a cash desk
        $unit = $total % 100 === 0 && array_filter($weights, fn ($w) => $w % 100 !== 0) === [] ? 100 : 1;
        [$total, $sum] = [intdiv($total, $unit), max(1, intdiv($sum, $unit))];

        $out = $rest = [];
        foreach ($weights as $k => $w) {
            $exact = $total * intdiv($w, $unit);
            $out[$k] = intdiv($exact, $sum);
            $rest[$k] = $exact % $sum;
        }
        arsort($rest);
        foreach (array_slice(array_keys($rest), 0, $total - array_sum($out)) as $k) {
            $out[$k]++;
        }

        return array_map(fn ($v) => $v * $unit, $out);
    }

    private static function overCap(BillingSettings $settings): never
    {
        throw new RuleViolation('manual_discount_over_cap', __('A manual discount can be at most :p% of the fees. Ask the owner to raise the limit in the settings.', [
            'p' => rtrim(rtrim($settings->manualDiscountMaxPercent(), '0'), '.')]));
    }
}
