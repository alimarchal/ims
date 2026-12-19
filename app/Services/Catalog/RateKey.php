<?php

namespace App\Services\Catalog;

use App\Models\Fee\FeeRate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** The identity of a rate history: fee type x course | program | global x pace (null = any) x branch (null = all). */
final class RateKey
{
    public const COLUMNS = ['fee_type_id', 'course_id', 'program_id', 'pace_plan_id', 'branch_id'];

    public static function of(object|array $row): string
    {
        $get = fn (string $c) => is_array($row) ? ($row[$c] ?? null) : ($row->{$c} ?? null);

        return implode('|', array_map(fn ($c) => $get($c) ?? '-', self::COLUMNS));
    }

    /** @param array<string, mixed> $key @return array<string, string|null> */
    public static function normalise(array $key): array
    {
        $out = [];
        foreach (self::COLUMNS as $c) {
            $out[$c] = ($key[$c] ?? null) === '' ? null : ($key[$c] ?? null);
        }

        return $out;
    }

    public static function constrain(Builder|QueryBuilder $query, array $key): Builder|QueryBuilder
    {
        foreach (self::COLUMNS as $c) {
            $key[$c] ?? null ? $query->where($c, $key[$c]) : $query->whereNull($c);
        }

        return $query;
    }
}
