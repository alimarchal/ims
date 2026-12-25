<?php

use App\Services\Pdf\Figure;

test('printed figures use separators, brackets for negatives and a dash for zero', function () {
    expect(Figure::money('1234567.5'))->toBe('1,234,567.50')
        ->and(Figure::money('-2500'))->toBe('(2,500.00)')
        ->and(Figure::money('0.00'))->toBe('-')
        ->and(Figure::money(null))->toBe('')
        ->and(Figure::money('1500', 0))->toBe('1,500');
});

test('columns are added in paisa', function () {
    expect(Figure::sum([['a' => '0.10'], ['a' => '0.20'], ['a' => null]], 'a'))->toBe('0.30')
        ->and(Figure::sum([(object) ['a' => '-1.05']], 'a'))->toBe('-1.05');
});
