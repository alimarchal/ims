# Billing -> core: `DiscountScheme::discountFor()` needs bcmath, which is not installed

`app/Models/Fee/DiscountScheme.php` (lines 76-79) calls `bcdiv`, `bcmul`, `bccomp` and `bcadd`. The PHP build here has no
`bcmath` extension (`php -m` lists `intl` but not `bcmath`), so any call fails with "Call to undefined function bcdiv()".

Billing does not call it: `ScheduleGenerator::discountFor()` works the same rule out in integer paisa
(`App\Services\Billing\Money`). Two possible fixes:

1. Add `ext-bcmath` to `composer.json` and to the server/Docker image, or
2. Replace the bc* calls with integer-paisa maths, for example with `App\Services\Billing\Money::percent/min`. They are the same
   rounding (half-up to 2 decimals).

Until this is fixed, any other module that calls `DiscountScheme::discountFor()` will hit the same error.
