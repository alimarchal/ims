<?php

namespace App\Services\Enrollment;

/** What a calendar change does (or did) to the schedules, summed over the branches, with the one line the office reads. */
final class CalendarMove
{
    /** @var array<string, array{0: int, 1: int}> student => fewest and most days a fee moves later */
    public array $later = [];

    /** @var array<string, array{0: int, 1: int}> student => fewest and most days a fee comes back */
    public array $back = [];

    /** @var array<string, true> students with a course that moves */
    public array $students = [];

    /** @var array<string, string> students whose seat was given away: their course keeps the later dates (id => name) */
    public array $kept = [];

    /** @var array<string, string> rooms with more students than seats on some day after the move */
    public array $overfull = [];

    public int $enrollments = 0;

    public int $runs = 0;

    /** Fees that move later although a late fine was already added (fines are never changed here). */
    public int $fined = 0;

    public bool $failed = false;

    public function fee(string $studentId, int $days, bool $fined): void
    {
        $list = $days > 0 ? 'later' : 'back';
        $n = abs($days);
        [$min, $max] = $this->{$list}[$studentId] ?? [$n, $n];
        $this->{$list}[$studentId] = [min($min, $n), max($max, $n)];
        $this->fined += $days > 0 && $fined ? 1 : 0;
    }

    public function add(self $o): void
    {
        foreach (['later', 'back'] as $list) {
            foreach ($o->{$list} as $student => [$min, $max]) {
                [$a, $b] = $this->{$list}[$student] ?? [$min, $max];
                $this->{$list}[$student] = [min($a, $min), max($b, $max)];
            }
        }
        foreach (['students', 'kept', 'overfull'] as $list) {
            $this->{$list} += $o->{$list};
        }
        foreach (['enrollments', 'runs', 'fined'] as $n) {
            $this->{$n} += $o->{$n};
        }
    }

    public function isEmpty(): bool
    {
        return $this->students === [] && $this->later === [] && $this->back === [] && $this->kept === [] && ! $this->failed;
    }

    /** @param bool $done false = before saving ("fee dates move"), true = afterwards ("moved") */
    public function message(bool $done): string
    {
        if ($this->failed) {
            return __('The class and fee dates could not be moved. Save the day once more; if it happens again, call support.');
        }
        $out = [];
        foreach (['later', 'back'] as $list) {
            if ($this->{$list} === []) {
                continue;
            }
            $text = match (true) {
                $list === 'later' && $done => '{1} 1 student: fee dates moved :days later.|[2,*] :n students: fee dates moved :days later.',
                $list === 'later' => '{1} 1 student: fee dates move :days later.|[2,*] :n students: fee dates move :days later.',
                $done => '{1} 1 student: fee dates came back by :days.|[2,*] :n students: fee dates came back by :days.',
                default => '{1} 1 student: fee dates come back by :days.|[2,*] :n students: fee dates come back by :days.',
            };
            $n = count($this->{$list});
            $out[] = trans_choice($text, $n, ['n' => $n, 'days' => self::days(min(array_column($this->{$list}, 0)), max(array_column($this->{$list}, 1)))]);
        }
        $n = count(array_diff_key($this->students, $this->later, $this->back, $this->kept));
        if ($n > 0) {
            $out[] = trans_choice($done ? '{1} 1 student: class dates changed, fee dates stay.|[2,*] :n students: class dates changed, fee dates stay.'
                : '{1} 1 student: class dates change, fee dates stay.|[2,*] :n students: class dates change, fee dates stay.', $n, ['n' => $n]);
        }
        if ($this->kept !== []) {
            $n = count($this->kept);
            $out[] = trans_choice('{1} 1 student keeps the later dates because the seat is taken: :names.|[2,*] :n students keep the later dates because their seat is taken: :names.', $n,
                ['n' => $n, 'names' => implode(', ', array_slice($this->kept, 0, 5)).($n > 5 ? ' …' : '')]);
        }
        if ($this->fined > 0) {
            $out[] = trans_choice('{1} 1 of these fees already has a late fine: it is not changed.|[2,*] :n of these fees already have a late fine: it is not changed.', $this->fined, ['n' => $this->fined]);
        }
        if ($this->overfull !== []) {
            $out[] = __('More students than seats on some days: :rooms.', ['rooms' => implode(', ', array_slice($this->overfull, 0, 5))]);
        }

        return $out === [] ? __('No student dates change.') : implode(' ', $out);
    }

    private static function days(int $min, int $max): string
    {
        return $min === $max ? trans_choice('{1} 1 day|[2,*] :n days', $max, ['n' => $max]) : __(':a to :b days', ['a' => $min, 'b' => $max]);
    }
}
