<?php

declare(strict_types=1);

namespace Extensions\SSO\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Service\TimezoneService;
use Extensions\SSO\App\Exceptions\SSOLoginException;
use Extensions\SSO\App\Http\Middleware\EnsureSSOSession;
use Extensions\SSO\App\Services\OidcClient;
use Extensions\SSO\App\Services\SSOConfig;
use Extensions\SSO\App\Services\SSOUserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SSOController extends Controller
{
    private const string SESSION_KEY = 'sso.request';

    public function __construct(private readonly SSOConfig $config, private readonly OidcClient $client) {}

    public function redirect(Request $request, TimezoneService $timezoneService): RedirectResponse
    {
        abort_unless($this->config->isConfigured(), 404);

        $timezone = $request->query('timezone');
        if (! is_string($timezone) || ! $timezoneService->isValid($timezone)) {
            $timezone = is_string($timezone) ? $timezoneService->mapLegacyTimezone($timezone) : null;
        }

        $login = [
            'state' => Str::random(40),
            'nonce' => Str::random(40),
            'code_verifier' => Str::random(64),
            'timezone' => $timezone ?? 'UTC',
        ];

        try {
            $url = $this->client->authorizationUrl($login['state'], $login['nonce'], $login['code_verifier']);
        } catch (SSOLoginException $exception) {
            return $this->refuse($exception);
        }
        $request->session()->put(self::SESSION_KEY, $login);

        return redirect()->away($url);
    }

    public function callback(Request $request, SSOUserService $userService): RedirectResponse
    {
        abort_unless($this->config->isConfigured(), 404);

        try {
            // Pulled, so every state can be used only once
            /** @var array{state: string, nonce: string, code_verifier: string, timezone: string}|null $login */
            $login = $request->session()->pull(self::SESSION_KEY);
            $state = $request->query('state');
            if ($login === null || ! is_string($state) || ! hash_equals($login['state'], $state)) {
                throw new SSOLoginException('The state is missing or wrong');
            }

            $code = $request->query('code');
            if (! is_string($code) || $code === '') {
                throw new SSOLoginException('The provider returned no code');
            }

            $claims = $this->client->exchangeCode($code, $login['code_verifier'], $login['nonce']);
            $user = $userService->resolveUser($claims, $login['timezone']);
        } catch (SSOLoginException $exception) {
            return $this->refuse($exception);
        }

        EnsureSSOSession::markSession($request, $user);

        // SSO replaces the password, not the second factor that a user set up in solidtime
        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);

            return redirect()->route('two-factor.login');
        }

        // Not remembered: once the session ends, the provider decides again whether the user may log in
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->intended(RouteServiceProvider::HOME);
    }

    private function refuse(SSOLoginException $exception): RedirectResponse
    {
        Log::warning('SSO: sign-in refused: '.$exception->getMessage(), array_filter([
            'reason' => $exception->getPrevious()?->getMessage(),
        ]));

        return redirect()->route('login')->with('message', __($exception->userMessage));
    }
}
