<?php

// Human document numbers served by App\Services\NumberSequenceService (locked, gapless).
// Placeholders: {company} (company short_name/slug, upper), {branch} (branch code), {yy}/{yyyy} (year).
// scope: branch (counter per company+branch) | company. yearly: restart at 1 every calendar year.
// Modules may add types in their config/modules/<module>.php under 'numbering' => ['type' => [...]].
return [
    'types' => [
        'admission' => ['prefix' => '{branch}-{yy}-', 'padding' => 5, 'scope' => 'branch', 'yearly' => true],
        'invoice' => ['prefix' => 'INV-{branch}-{yy}-', 'padding' => 6, 'scope' => 'branch', 'yearly' => true],
        'receipt' => ['prefix' => 'RCT-{branch}-{yy}-', 'padding' => 6, 'scope' => 'branch', 'yearly' => true],
        'refund' => ['prefix' => 'RFD-{branch}-{yy}-', 'padding' => 5, 'scope' => 'branch', 'yearly' => true],
        'certificate' => ['prefix' => '{company}-{yy}-', 'padding' => 6, 'scope' => 'company', 'yearly' => true],
    ],
];
