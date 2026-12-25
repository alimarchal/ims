<?php

use App\Exceptions\RuleViolation;
use App\Exceptions\TenantViolationException;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsurePasswordIsCurrent;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\KeepSessionChoices;
use App\Http\Middleware\PreventDuplicateSubmissions;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Support\Database\Concurrency;
use App\Support\Tenancy\OtherBranch;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // routes/api/*.php: stateless JSON API under /api (each file names its own auth + throttle).
            Route::middleware('api')->prefix('api')->group(function () {
                foreach (glob(base_path('routes/api/*.php')) ?: [] as $file) {
                    require $file;
                }
            });
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(EnsureInstalled::class);
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            KeepSessionChoices::class,
            ResolveTenant::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            PreventDuplicateSubmissions::class,
        ]);

        // The chosen branch must be known before {invoice}, {payment} ... are looked up, or records are searched in the user's default branch.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveTenant::class);
        $middleware->prependToPriorityList(before: ResolveTenant::class, prepend: KeepSessionChoices::class);

        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'password.current' => EnsurePasswordIsCurrent::class,
        ]);

        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo(fn () => config('ims.home', '/dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia')),
        );

        $exceptions->dontReport([RuleViolation::class]);

        // Business rule refused: JSON 422 {message, reason}; Inertia/browser: back with flash `rule` (blurred modal in the UI).
        $refuse = function (RuleViolation $e, Request $request) {
            if ($request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return response()->json(['message' => $e->getMessage(), 'reason' => $e->reason] + ($e->context ? ['context' => $e->context] : []), $e->status);
            }

            return back(303)->withInput($request->except(['password', 'password_confirmation', 'current_password']))
                ->with('rule', ['reason' => $e->reason, 'message' => $e->getMessage()]);
        };
        $exceptions->render($refuse);

        // Two people saved the same thing at the same moment and the services' own locks and retries did not settle it.
        $exceptions->render(fn (PDOException $e, Request $request) => $e instanceof UniqueConstraintViolationException || Concurrency::caused($e)
            ? $refuse(new RuleViolation('try_again', __('Someone saved at the same moment. Please try again.')), $request) : null);

        $exceptions->render(function (TenantViolationException $e, Request $request) {
            abort(403, $e->getMessage());
        });

        // Inertia visits get the Errors/Error page instead of Laravel's HTML error view.
        $exceptions->respond(function ($response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            if ($list = OtherBranch::redirect($e, $request)) {
                return $list;
            }

            $why = OtherBranch::explain($e, $request);
            // a page opened directly gets the same error page when there is something useful to say (a link in a new tab)
            $page = $request->header('X-Inertia') || ($status === 404 && $why['message'] !== null && $request->user() !== null && ! $request->expectsJson());

            if (! $page || ! in_array($status, [403, 404, 419, 429, 500, 503], true) || (app()->hasDebugModeEnabled() && $status === 500)) {
                return $response;
            }

            if ($status === 419) {
                return back()->with('error', __('The page expired, please try again.'));
            }

            return Inertia::render('Errors/Error', ['status' => $status] + $why)->toResponse($request)->setStatusCode($status);
        });
    })->create();
