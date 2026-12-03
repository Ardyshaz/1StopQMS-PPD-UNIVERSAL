<?php

namespace App\Providers;

use App\Contracts\GoogleWorkspaceAuthenticator;
use App\Services\GoogleWorkspaceService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(GoogleWorkspaceAuthenticator::class, fn (): GoogleWorkspaceAuthenticator => new GoogleWorkspaceService(config('services.google_workspace')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)->by((string) $request->input('email').'|'.$request->ip()));
        RateLimiter::for('google-login', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('checkin', fn (Request $request): Limit => Limit::perMinute(20)->by($request->ip()));
        RateLimiter::for('ticket-create', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip().'|'.hash('sha256', (string) $request->route('token'))));
        RateLimiter::for('display-voice', fn (Request $request): array => [
            Limit::perMinute(60)->by('display-voice:global'),
            Limit::perMinute(30)->by('display-voice:ip:'.$request->ip()),
        ]);
    }
}
