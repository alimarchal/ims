<?php

namespace App\Http\Controllers\Promotions;

use App\Http\Controllers\Controller;
use App\Services\Promotions\PublicOffers;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;

/**
 * Public page opened by the QR on a coupon card (`/o/{code}`): offer wording and validity only. No login, no names, no counts,
 * no branch data; unknown and malformed codes get the same "not found" page, misses are throttled harder (anti-guessing).
 */
class PublicOfferController extends Controller
{
    public const MISS_LIMIT = 20;

    public function show(Request $request, string $code): Response
    {
        $key = 'offer-miss:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MISS_LIMIT)) {
            return $this->page(null, 429);
        }

        $offer = PublicOffers::find($code);
        if ($offer === null) {
            RateLimiter::hit($key, 600);

            return $this->page(null, 404);
        }

        return $this->page($offer, 200);
    }

    /** @param array<string, mixed>|null $offer */
    private function page(?array $offer, int $status): Response
    {
        return response(view('promotions.public', ['o' => $offer, 'appName' => config('app.name'), 'nonce' => Vite::cspNonce()])->render(), $status, [
            'Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
