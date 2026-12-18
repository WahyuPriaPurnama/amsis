<?php

namespace App\Providers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureAuthorization();
        $this->configureLocalization();
        $this->configureHttpsScheme();
    }

    private function configureAuthorization(): void
    {
        Gate::before(function ($user, string $ability): ?bool {
            return $user?->hasRole('super-admin') ? true : null;
        });
    }

    private function configureLocalization(): void
    {
        config(['app.locale' => 'id']);
        Carbon::setLocale('id');
        date_default_timezone_set('Asia/Jakarta');
        Paginator::useBootstrapFive();
    }

    private function configureHttpsScheme(): void
    {
        if ($this->app->runningInConsole()) {
            return;
        }

        if ($this->shouldForceHttps(request())) {
            URL::forceScheme('https');
        }
    }

    private function shouldForceHttps(Request $request): bool
    {
        $forwardedProto = strtolower((string) $request->header('x-forwarded-proto'));

        return $request->isSecure()
            || $forwardedProto === 'https'
            || str_contains($request->getHost(), 'ngrok');
    }
}
