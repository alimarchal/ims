<?php

namespace App\Providers;

use App\Services\Access\EffectivePermissions;
use App\Support\Console\FreshCommand;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\RawQueryScope;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Console\Migrations\FreshCommand as BaseFreshCommand;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // scoped = one instance per request / per queued job (Octane and queue safe)
        $this->app->scoped(CurrentTenant::class);
        $this->app->scoped(EffectivePermissions::class);

        // migrate:fresh gains --empty (a real, empty institute)
        $this->app->extend(BaseFreshCommand::class, fn ($command, $app) => new FreshCommand($app['migrator']));
    }

    public function boot(): void
    {
        RawQueryScope::register();

        Model::preventLazyLoading(! $this->app->isProduction());

        Password::defaults(fn () => Password::min((int) config('ims.security.password_min_length', 8))->letters()->numbers());

        RateLimiter::for('login', function (Request $request) {
            $max = (int) config('ims.security.login_max_attempts', 5);

            return [
                Limit::perMinute($max)->by(strtolower((string) $request->input('email')).'|'.$request->ip()),
                Limit::perMinute($max * 4)->by('ip|'.$request->ip()),
            ];
        });

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('public', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
    }
}
