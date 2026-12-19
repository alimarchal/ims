<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\AiInsights;
use App\Services\Dashboard\DashboardScope;
use App\Services\Dashboard\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** `dashboard` route: a role based overview computed by aggregate queries (cached 60 s per tenant + branch + role). */
class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $service) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Dashboard/Index', [
            'dashboard' => $this->service->forUser($user),
            'ai' => AiInsights::available() && in_array(DashboardScope::kindFor($user), ['owner', 'manager'], true),
        ]);
    }

    /** Lazy AI insight lines (an external call: never part of the page load). */
    public function insights(Request $request): JsonResponse
    {
        $user = $request->user();
        $scope = DashboardScope::forUser($user);

        return response()->json(['lines' => AiInsights::lines($scope, $this->service->forUser($user), app()->getLocale() === 'ur' ? 'ur' : 'en')]);
    }
}
