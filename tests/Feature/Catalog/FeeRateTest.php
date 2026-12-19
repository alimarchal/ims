<?php

namespace Tests\Feature\Catalog;

use App\Exceptions\RuleViolation;
use App\Models\Fee\FeeRate;
use App\Services\Catalog\FeeRateService;
use App\Services\Catalog\RateBook;
use App\Services\Fees\FeeRateResolver;
use Illuminate\Support\Facades\DB;

class FeeRateTest extends CatalogTestCase
{
    private function key(string $course = 'PS'): array
    {
        return ['fee_type_id' => $this->id('fee_types', 'tuition'), 'course_id' => $this->id('courses', $course)];
    }

    public function test_new_rate_closes_the_previous_one_the_day_before(): void
    {
        $this->as($this->branch, function () {
            $service = app(FeeRateService::class);
            $service->add($this->key(), '4000', '2027-06-01', null, 'Summer increase', $this->owner);

            $rates = FeeRate::query()->where('course_id', $this->id('courses', 'PS'))->where('fee_type_id', $this->id('fee_types', 'tuition'))->orderBy('effective_from')->get();
            $this->assertCount(2, $rates);
            $this->assertSame('2027-05-31', $rates[0]->effective_to->toDateString());
            $this->assertSame(['4000.00', '2027-06-01', null], [$rates[1]->amount, $rates[1]->effective_from->toDateString(), $rates[1]->effective_to]);

            $resolver = app(FeeRateResolver::class);
            $feeType = $this->id('fee_types', 'tuition');
            $course = $this->id('courses', 'PS');
            $this->assertSame('3500.00', $resolver->resolve($feeType, $course, null, null, null, '2027-05-31')->amount);
            $this->assertSame('4000.00', $resolver->resolve($feeType, $course, null, null, null, '2027-06-01')->amount);
        });
    }

    public function test_a_future_dated_rate_is_used_only_for_later_invoices(): void
    {
        $this->as($this->branch, function () {
            // seeded global tuition: 3000 until 2027-01-31, 3500 from 2027-02-01 (scheduled increase)
            $resolver = app(FeeRateResolver::class);
            $tuition = $this->id('fee_types', 'tuition');
            $this->assertSame('3000.00', $resolver->resolve($tuition, $this->id('courses', 'WORD'), null, null, null, '2027-01-31')->amount);
            $this->assertSame('3500.00', $resolver->resolve($tuition, $this->id('courses', 'WORD'), null, null, null, '2027-02-01')->amount);

            // an interrupting future rate inherits the end of the one it interrupts; the scheduled 3500 stays
            app(FeeRateService::class)->add(['fee_type_id' => $tuition], '3200', '2027-01-15', null, null, $this->owner);
            $resolver->flush();
            $this->assertSame('3000.00', $resolver->resolve($tuition, $this->id('courses', 'WORD'), null, null, null, '2027-01-14')->amount);
            $this->assertSame('3200.00', $resolver->resolve($tuition, $this->id('courses', 'WORD'), null, null, null, '2027-01-31')->amount);
            $this->assertSame('3500.00', $resolver->resolve($tuition, $this->id('courses', 'WORD'), null, null, null, '2027-02-01')->amount);

            // the in-memory book used by the price list ranks exactly like the resolver
            foreach (['2027-01-14', '2027-01-31', '2027-02-01'] as $date) {
                $book = RateBook::forDate($date);
                foreach (['WORD', 'PS', 'ANDROID'] as $code) {
                    foreach (['regular', 'crash'] as $pace) {
                        $expected = $resolver->resolve($tuition, $this->id('courses', $code), null, $this->id('pace_plans', $pace), null, $date);
                        $this->assertSame($expected?->id, $book->resolve($tuition, $this->id('courses', $code), null, $this->id('pace_plans', $pace))?->id, "$date $code $pace");
                    }
                }
            }
        });
    }

    public function test_overlapping_rates_are_rejected_with_a_friendly_error(): void
    {
        $this->as($this->branch, function () {
            $service = app(FeeRateService::class);
            $service->add($this->key(), '4000', '2027-06-01', null, null, $this->owner);

            // explicit end date that runs into the later rate
            try {
                $service->add($this->key(), '3700', '2027-03-01', '2027-07-31', null, $this->owner);
                $this->fail('overlap not rejected');
            } catch (RuleViolation $e) {
                $this->assertSame('fee_rate_overlap', $e->reason);
            }

            // a second rate starting the very same day
            try {
                $service->add($this->key(), '4100', '2027-06-01', null, null, $this->owner);
                $this->fail('same start not rejected');
            } catch (RuleViolation $e) {
                $this->assertSame('fee_rate_same_start', $e->reason);
            }
            $this->assertSame(2, FeeRate::query()->where('course_id', $this->id('courses', 'PS'))->where('fee_type_id', $this->id('fee_types', 'tuition'))->count());
        });

        // and the database itself refuses an overlap that bypasses the service
        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->expectExceptionMessage('fee_rates_no_overlap');
        DB::table('fee_rates')->insert(['id' => (string) \Illuminate\Support\Str::uuid7(), 'company_id' => $this->company->id, 'fee_type_id' => $this->id('fee_types', 'tuition'),
            'course_id' => $this->id('courses', 'PS'), 'amount' => 1, 'effective_from' => '2027-06-10', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_overlap_over_http_opens_the_rule_modal(): void
    {
        $owner = $this->owner;
        $payload = ['fee_type_id' => $this->id('fee_types', 'tuition'), 'target' => 'course', 'course_id' => $this->id('courses', 'PS'), 'amount' => '4000', 'effective_from' => '2027-06-01'];
        $this->actingAs($owner)->post('/fees/rates', $payload)->assertSessionHas('success');

        $this->actingAs($owner)->post('/fees/rates', $payload)->assertSessionHas('rule.reason', 'fee_rate_same_start');
        $this->actingAs($owner)->post('/fees/rates', ['effective_from' => '2027-03-01', 'effective_to' => '2027-07-31', 'amount' => '3700'] + $payload)
            ->assertSessionHas('rule.reason', 'fee_rate_overlap');
    }

    public function test_used_rates_are_history_and_unused_scheduled_rates_can_be_removed(): void
    {
        $this->as($this->branch, function () {
            $service = app(FeeRateService::class);
            $new = $service->add($this->key(), '4000', '2027-06-01', null, null, $this->owner);
            $old = FeeRate::query()->where('course_id', $this->id('courses', 'PS'))->where('amount', '3500')->first();
            $this->assertSame('2027-05-31', $old->effective_to->toDateString());

            $s = $this->student();
            $this->billed($s, $old, '2027-01-20');
            try {
                $service->correct($old, '3600', null);
                $this->fail('a used rate must not change');
            } catch (RuleViolation $e) {
                $this->assertSame('fee_rate_in_use', $e->reason);
            }

            $service->correct($new, '4200', 'typo');
            $this->assertSame('4200.00', $new->refresh()->amount);

            $service->remove($new);
            $this->assertNull($old->refresh()->effective_to, 'removing the scheduled rate reopens the previous one');
        });
    }

    public function test_permissions(): void
    {
        $payload = ['fee_type_id' => $this->id('fee_types', 'tuition'), 'target' => 'global', 'amount' => '3100', 'effective_from' => '2027-09-01'];

        foreach (['accountant', 'receptionist', 'branch_manager', 'teacher'] as $role) {
            $this->actingAs($this->staff([$role]))->post('/fees/rates', $payload)->assertForbidden();
        }
        foreach (['accountant', 'receptionist', 'branch_manager'] as $role) {
            $this->actingAs($this->staff([$role]))->get('/fees/rates')->assertOk();
            $this->actingAs($this->staff([$role]))->get('/fees/price-list')->assertOk();
        }
        $this->actingAs($this->staff(['teacher']))->get('/fees/rates')->assertForbidden();
        $this->actingAs($this->staff(['head_office_admin']))->post('/fees/rates', $payload)->assertSessionHas('success');
    }

    public function test_rate_page_of_one_institute_never_shows_another_institutes_rates(): void
    {
        $other = app(\App\Actions\CreateCompanyWithDefaults::class)(['name' => 'Other', 'short_name' => 'OTH1', 'owner_name' => 'O', 'owner_email' => 'o@other.test', 'owner_password' => 'secret-123']);
        CatalogSeederAlias::seed($other['company']->id);
        $foreign = app(\App\Support\Tenancy\CurrentTenant::class)->runAs($other['company']->id, null, fn () => FeeRate::query()->first());

        $this->actingAs($this->owner)->put('/fees/rates/'.$foreign->id, ['amount' => '1'])->assertNotFound();
        $this->actingAs($this->owner)->delete('/fees/rates/'.$foreign->id)->assertNotFound();
    }
}

/** tiny alias so the test reads naturally */
final class CatalogSeederAlias
{
    public static function seed(string $companyId): void
    {
        \Database\Seeders\CatalogSeeder::seedFor($companyId);
    }
}
