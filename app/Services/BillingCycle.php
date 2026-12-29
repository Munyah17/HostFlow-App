<?php

declare(strict_types=1);

namespace App\Services;

final class BillingCycle
{
    public const MONTHS = [
        'monthly' => 1,
        'quarterly' => 3,
        'semiannual' => 6,
        'annual' => 12,
    ];

    public const LABELS = [
        'monthly' => 'Monthly',
        'quarterly' => 'Quarterly',
        'semiannual' => 'Semiannual',
        'annual' => 'Annual',
    ];

    public static function isValid(?string $cycle): bool
    {
        return isset(self::MONTHS[(string) $cycle]);
    }

    /**
     * Add one billing period to a date. End-of-month dates are clamped
     * (e.g. 31 Jan + 1 month = 28/29 Feb) instead of overflowing.
     */
    public static function addPeriod(string $date, string $cycle, int $periods = 1): string
    {
        $months = self::MONTHS[$cycle] * $periods;
        $d = new \DateTimeImmutable($date);
        $day = (int) $d->format('d');
        $first = $d->modify('first day of this month')->modify(sprintf('%+d months', $months));
        $lastDay = (int) $first->format('t');
        return $first->setDate((int) $first->format('Y'), (int) $first->format('m'), min($day, $lastDay))->format('Y-m-d');
    }

    /**
     * Universal billing calendar: every due date is the 1st of a month.
     * The DAY is universal; the MONTH is per-client — longer cycles count
     * their months forward from the client's own anchor month.
     */

    /** First day of the month containing $date. */
    public static function monthStart(string $date): string
    {
        return (new \DateTimeImmutable($date))->modify('first day of this month')->format('Y-m-d');
    }

    /** First day of the month after the one containing $date. */
    public static function firstOfNextMonth(string $date): string
    {
        return (new \DateTimeImmutable($date))->modify('first day of next month')->format('Y-m-d');
    }

    /**
     * Align a date forward to the universal billing day: unchanged when already
     * the 1st, otherwise the 1st of the following month. Never moves backward,
     * so aligning can never shorten a client's paid time.
     */
    public static function alignForwardToFirst(string $date): string
    {
        return (int) (new \DateTimeImmutable($date))->format('j') === 1
            ? $date
            : self::firstOfNextMonth($date);
    }

    /**
     * Next aligned due date after activation: the 1st of the month after the
     * signup month. The signup month itself is covered by the prorated first invoice.
     */
    public static function activationDueDate(string $signupDate): string
    {
        return self::firstOfNextMonth($signupDate);
    }

    /**
     * Prorated price for the remainder of the signup month at the monthly-equivalent
     * rate. Signup day through month-end, inclusive. A signup on the 1st prorates
     * to exactly one month.
     */
    public static function proratedAmount(float $cyclePrice, string $cycle, string $signupDate): float
    {
        $monthly = self::monthlyEquivalent($cyclePrice, $cycle);
        $d = new \DateTimeImmutable($signupDate);
        $daysInMonth = (int) $d->format('t');
        $remaining = $daysInMonth - (int) $d->format('j') + 1;
        return round($monthly * ($remaining / $daysInMonth), 2);
    }

    /**
     * End of a renewal period: the natural cycle end, extended forward to the
     * universal billing day when necessary. Aligned services (due on the 1st)
     * always land exactly on the 1st; legacy anniversary services get a one-time
     * extension that aligns them without ever shortening paid time.
     */
    public static function alignedPeriodEnd(string $periodStart, string $cycle): string
    {
        return self::alignForwardToFirst(self::addPeriod($periodStart, $cycle));
    }

    /** The day-of-month renewal invoices go out for the following month's due date. */
    public static function invoiceWindowOpens(string $dueDate, int $invoiceDay = 25): string
    {
        $prev = (new \DateTimeImmutable($dueDate))->modify('first day of previous month');
        return $prev->setDate((int) $prev->format('Y'), (int) $prev->format('m'), min($invoiceDay, (int) $prev->format('t')))->format('Y-m-d');
    }

    /** Price of a plan for a cycle, or null if not offered. */
    public static function planPrice(array $plan, string $cycle): ?float
    {
        $value = $plan['price_' . $cycle] ?? null;
        return $value === null || $value === '' ? null : (float) $value;
    }

    /** Cycles offered by a plan with their prices. */
    public static function planCycles(array $plan): array
    {
        $out = [];
        foreach (array_keys(self::MONTHS) as $cycle) {
            $price = self::planPrice($plan, $cycle);
            if ($price !== null) {
                $out[$cycle] = $price;
            }
        }
        return $out;
    }

    /** Equivalent monthly amount (for MRR). */
    public static function monthlyEquivalent(float $price, string $cycle): float
    {
        return $price / (self::MONTHS[$cycle] ?? 1);
    }
}
