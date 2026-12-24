<?php

use App\Rules\Cnic;
use App\Rules\PakistaniMobile;
use App\Rules\PakistaniPhone;
use App\Support\Validation\Fields;
use App\Support\Validation\Normalize;
use App\Support\Validation\Pk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Shared validation rules and normalisers for phones, CNIC / B-Form, e-mail and amounts (no database needed). */
uses(TestCase::class);

function passes(array $rules, mixed $value): bool
{
    return Validator::make(['f' => $value], ['f' => $rules])->passes();
}

dataset('mobiles typed many ways', [
    'local dashed' => ['0300-1234567'],
    'local plain' => ['03001234567'],
    'no trunk zero' => ['3001234567'],
    'plus 92 spaced' => ['+92 300 1234567'],
    '92 prefix' => ['923001234567'],
    '0092 prefix' => ['0092 300 1234567'],
    'urdu digits' => ['۰۳۰۰۱۲۳۴۵۶۷'],
    'brackets' => ['(0300) 123-4567'],
]);

it('normalises every common mobile form to E.164', function (string $typed) {
    expect(Pk::mobile($typed))->toBe('+923001234567')
        ->and(passes([new PakistaniMobile], $typed))->toBeTrue();
})->with('mobiles typed many ways');

it('refuses numbers that are not Pakistani mobiles', function (string $bad) {
    expect(Pk::mobile($bad))->toBeNull()
        ->and(passes([new PakistaniMobile], $bad))->toBeFalse();
})->with(['0123-4567890', '0300-123456', '0300-12345678', '051-1234567', 'abc', '+44 20 7946 0958']);

it('accepts landlines as phones and foreign numbers only when international', function () {
    expect(Pk::phone('051-1234567'))->toBe('+92511234567')
        ->and(Pk::phone('05822-123456'))->toBe('+925822123456')
        ->and(Pk::landline('0300-1234567'))->toBeNull()
        ->and(passes([new PakistaniPhone], '05822-123456'))->toBeTrue()
        ->and(passes([new PakistaniPhone(landlineOnly: true)], '0300-1234567'))->toBeFalse()
        ->and(passes([new PakistaniPhone], '+44 20 7946 0958'))->toBeFalse()
        ->and(passes([new PakistaniPhone(international: true)], '+44 20 7946 0958'))->toBeTrue()
        ->and(Pk::phone('+44 20 7946 0958', true))->toBe('+442079460958');
});

it('validates CNIC / B-Form format and plausibility', function () {
    foreach (['82101-1234567-1', '8210112345671', '82101 1234567 1', '۸۲۱۰۱-۱۲۳۴۵۶۷-۱'] as $ok) {
        expect(passes([new Cnic], $ok))->toBeTrue($ok)->and(Pk::cnic($ok))->toBe('8210112345671');
    }
    foreach (['12345-123456-1', '82101-1234567-', '821011234567', '82101-1234567-12', 'abcde-fghijkl-m'] as $badFormat) {
        expect(passes([new Cnic], $badFormat))->toBeFalse($badFormat);
    }
    foreach (['00000-0000000-0', '11111-1111111-1', '01234-5678901-2', '12345-6789012-3'] as $placeholder) {
        expect(passes([Cnic::bForm()], $placeholder))->toBeFalse($placeholder);
    }
});

it('explains failures in Urdu when the user works in Urdu', function () {
    app()->setLocale('ur');
    $v = Validator::make(['cnic' => '00000-0000000-0', 'mobile' => '0123', 'email' => 'x'], [
        'cnic' => [new Cnic], 'mobile' => [new PakistaniMobile], 'email' => Fields::email(),
    ]);

    expect($v->errors()->first('cnic'))->toContain('شناختی کارڈ')
        ->and($v->errors()->first('mobile'))->toContain('0300-1234567')
        ->and($v->errors()->first('mobile'))->toContain('موبائل')
        ->and($v->errors()->first('email'))->toContain('ای میل');

    app()->setLocale('en');
    expect(Validator::make(['m' => '0123'], ['m' => [new PakistaniMobile]])->errors()->first('m'))
        ->toBe('Enter a Pakistani mobile number like 0300-1234567.');
});

it('rule sets refuse negative or over-precise amounts and percentages outside 0-100', function () {
    expect(passes(Fields::amount(), '12500'))->toBeTrue()
        ->and(passes(Fields::amount(), '12500.50'))->toBeTrue()
        ->and(passes(Fields::amount(), '-1'))->toBeFalse()
        ->and(passes(Fields::amount(), '1.005'))->toBeFalse()
        ->and(passes(Fields::amount(positive: true), '0'))->toBeFalse()
        ->and(passes(Fields::percent(), '100'))->toBeTrue()
        ->and(passes(Fields::percent(), '100.01'))->toBeFalse()
        ->and(passes(Fields::percent(), '-5'))->toBeFalse()
        ->and(passes(Fields::postalCode(), '13100'))->toBeTrue()
        ->and(passes(Fields::postalCode(), '1310'))->toBeFalse()
        ->and(passes(Fields::code(), 'RCP-2026/0012'))->toBeTrue()
        ->and(passes(Fields::code(), 'RCP 12'))->toBeFalse();
});

it('normalises request input before validation and leaves junk for the rule to reject', function () {
    $r = Request::create('/x', 'POST', [
        'phone' => '0300-1234567', 'bad' => '12', 'cnic' => '82101-1234567-1', 'email' => '  Ali@Example.PK ',
        'items' => [['amount' => 'Rs 12,500'], ['amount' => '1,000.50']], 'code' => ' rcp-12 ', 'empty' => '  ',
    ]);

    Normalize::request($r, ['phone' => 'mobile', 'bad' => 'mobile', 'cnic' => 'cnic', 'email' => 'email', 'items.*.amount' => 'amount', 'code' => 'code', 'empty' => 'text']);

    expect($r->input('phone'))->toBe('+923001234567')
        ->and($r->input('bad'))->toBe('12')
        ->and($r->input('cnic'))->toBe('8210112345671')
        ->and($r->input('email'))->toBe('ali@example.pk')
        ->and($r->input('items.0.amount'))->toBe('12500')
        ->and($r->input('items.1.amount'))->toBe('1000.50')
        ->and($r->input('code'))->toBe('RCP-12')
        ->and($r->input('empty'))->toBeNull();
});

it('prints phones and CNIC in their familiar grouping', function () {
    expect(Pk::displayPhone('+923001234567'))->toBe('0300-1234567')
        ->and(Pk::displayPhone('+92511234567'))->toBe('051-1234567')
        ->and(Pk::displayPhone('+925822123456'))->toBe('05822-123456')
        ->and(Pk::displayPhone('+92-5822-000000'))->toBe('05822-000000')
        ->and(Pk::displayPhone('+442079460958'))->toBe('+442079460958')
        ->and(Pk::displayPhone(null))->toBeNull()
        ->and(Pk::displayCnic('8210112345671'))->toBe('82101-1234567-1');
});
