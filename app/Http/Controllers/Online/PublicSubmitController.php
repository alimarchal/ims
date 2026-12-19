<?php

namespace App\Http\Controllers\Online;

use App\Http\Controllers\Controller;
use App\Services\Online\BookingService;
use App\Services\Online\FormGuard;
use App\Services\Online\OnlineSettings;
use App\Services\Online\OnlineTokens;
use App\Services\Online\PublicLinks;
use App\Services\Online\RegistrationService;
use App\Support\Validation\Fields;
use App\Support\Validation\Normalize;
use App\Support\Validation\Pk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * POST of the public forms. Order: link -> per-IP limit -> anti-spam (honeypot, time trap, sum) -> strict validation -> per-mobile limit ->
 * one DB transaction (idempotent on the form nonce) -> redirect to the opaque status / manage page. The branch must be one the link serves.
 */
class PublicSubmitController extends Controller
{
    public const IP_LIMIT = 10;      // submissions per IP per hour

    public const MOBILE_LIMIT = 3;   // submissions per mobile per day and institute

    public function register(Request $request, string $code, RegistrationService $service): RedirectResponse
    {
        $link = PublicLinks::find($code) ?? abort(404);
        $this->ipLimit($request);
        $nonce = FormGuard::verify($request, 'register|'.$link->id);
        if ($done = $this->replay('online_registrations', (string) $link->company_id, $nonce)) {
            return redirect(OnlineTokens::statusUrl($done), 303);
        }
        $branchId = PublicLinks::branchFor($link, 'register', $request->input('branch_id'));
        if ($branchId === null) {
            throw ValidationException::withMessages(['branch_id' => __('Please choose a branch.')]);
        }

        $f = OnlineSettings::for((string) $link->company_id, $branchId)['fields'];
        Normalize::request($request, ['name' => 'text', 'father_name' => 'text', 'mobile' => 'mobile', 'cnic' => 'cnic', 'email' => 'email', 'city' => 'text', 'coupon_code' => 'code']);
        $company = (string) $link->company_id;
        $off = fn (string $field) => $f[$field] ? [] : ['prohibited'];

        $d = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120', 'regex:/^[\pL\pM .\'-]+$/u'],
            'father_name' => [...$off('father_name'), 'nullable', 'string', 'max:120', 'regex:/^[\pL\pM .\'-]+$/u'],
            'gender' => ['required', Rule::in(['male', 'female'])],
            'mobile' => Fields::mobile(true),
            'whatsapp_opt_in' => ['sometimes', 'boolean'],
            'cnic' => [...$off('cnic'), ...Fields::cnic(false, true)],
            'email' => [...$off('email'), ...Fields::email(false, 190)],
            'city' => [...$off('city'), 'nullable', 'string', 'max:80', 'regex:/^[\pL\pM .\'-]+$/u'],
            'program_id' => [...$off('program'), 'nullable', 'uuid', Rule::exists('programs', 'id')->where('company_id', $company)->where('is_active', true)],
            'slot_id' => [...$off('slot'), 'nullable', 'uuid', Rule::exists('time_slots', 'id')->where('company_id', $company)->where('branch_id', $branchId)->where('is_active', true)],
            'coupon_code' => [...$off('coupon'), 'nullable', 'string', 'max:40', 'regex:/^[A-Z0-9-]+$/'],
            'photo' => [...$off('photo'), 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072', 'dimensions:min_width=120,min_height=120,max_width=6000,max_height=6000'],
            'locale' => ['nullable', Rule::in(['en', 'ur'])],
            'consent' => ['accepted'],
        ], ['consent.accepted' => __('Please confirm that the details are correct.')]);

        $this->mobileLimit($company, (string) $d['mobile']);
        $d['mobile'] = Pk::mobile((string) $d['mobile']);

        [$reg] = $service->submit($link, $branchId, $d, $request->file('photo'), $nonce, PublicLinks::utm($link, (array) $request->input('utm', [])), OnlineTokens::ipHash($request->ip()));

        return redirect(OnlineTokens::statusUrl($reg->id), 303);
    }

    public function book(Request $request, string $code, BookingService $service): RedirectResponse
    {
        $link = PublicLinks::find($code) ?? abort(404);
        $this->ipLimit($request);
        $nonce = FormGuard::verify($request, 'book|'.$link->id);
        if ($done = $this->replay('online_bookings', (string) $link->company_id, $nonce)) {
            return redirect(OnlineTokens::manageUrl($done), 303);
        }
        $branchId = PublicLinks::branchFor($link, 'book', $request->input('branch_id'));
        if ($branchId === null) {
            throw ValidationException::withMessages(['branch_id' => __('Please choose a branch.')]);
        }

        Normalize::request($request, ['name' => 'text', 'mobile' => 'mobile']);
        $d = $request->validate([
            'purpose' => ['required', Rule::in(['counselling', 'demo_class', 'admission', 'test'])],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'name' => ['required', 'string', 'min:3', 'max:120', 'regex:/^[\pL\pM .\'-]+$/u'],
            'mobile' => Fields::mobile(true),
            'whatsapp_opt_in' => ['sometimes', 'boolean'],
            'locale' => ['nullable', Rule::in(['en', 'ur'])],
        ]);

        $this->mobileLimit((string) $link->company_id, (string) $d['mobile']);
        $d['mobile'] = Pk::mobile((string) $d['mobile']);

        [$booking] = $service->book($link, $branchId, $d, $nonce, PublicLinks::utm($link, (array) $request->input('utm', [])), OnlineTokens::ipHash($request->ip()));

        return redirect(OnlineTokens::manageUrl($booking->id), 303);
    }

    /** The same form sent again (double click, refresh, retry after a timeout): go to the first submission's page. */
    private function replay(string $table, string $companyId, string $nonce): ?string
    {
        $id = DB::table($table)->where('company_id', $companyId)->where('idempotency_key', $nonce)->value('id');

        return $id !== null ? (string) $id : null;
    }

    private function ipLimit(Request $request): void
    {
        $key = FormGuard::ipKey($request);
        if (RateLimiter::tooManyAttempts($key, self::IP_LIMIT)) {
            throw ValidationException::withMessages(['form' => __('Too many forms from this connection. Please try again in an hour.')]);
        }
        RateLimiter::hit($key, 3600);
    }

    private function mobileLimit(string $companyId, string $mobile): void
    {
        $key = 'online-mobile:'.hash('sha256', $companyId.'|'.Pk::mobile($mobile));
        if (RateLimiter::tooManyAttempts($key, self::MOBILE_LIMIT)) {
            throw ValidationException::withMessages(['mobile' => __('Too many forms for this mobile number today. Please call us.')]);
        }
        RateLimiter::hit($key, 86400);
    }
}
