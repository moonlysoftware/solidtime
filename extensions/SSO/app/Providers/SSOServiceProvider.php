<?php

declare(strict_types=1);

namespace Extensions\SSO\App\Providers;

use App\Service\AuthenticationContract;
use Extensions\SSO\App\Console\UnlinkCommand;
use Extensions\SSO\App\Http\Middleware\EnsureSSOSession;
use Extensions\SSO\App\Services\SSOAuthentication;
use Extensions\SSO\App\Services\SSOConfig;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class SSOServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/config.php', 'sso');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->commands([UnlinkCommand::class]);

        $this->app->make(Kernel::class)->appendMiddlewareToGroup('web', EnsureSSOSession::class);

        // Core sets its defaults for these while booting, so they are replaced afterwards
        $this->app->booted(function (): void {
            $this->app->bind(AuthenticationContract::class, SSOAuthentication::class);

            Fortify::loginView(function () {
                $config = app(SSOConfig::class);
                $isConfigured = $config->isConfigured();

                return Inertia::render($isConfigured ? 'SSO::Login' : 'Auth/Login', [
                    'canResetPassword' => Route::has('password.request'),
                    'status' => session('status'),
                    ...($isConfigured ? [
                        'ssoUrl' => route('sso.redirect', absolute: false),
                        'ssoEnforced' => $config->isEnforced(),
                    ] : []),
                ]);
            });
        });
    }
}
