<?php

declare(strict_types=1);

namespace Extensions\SSO\App\Http\Middleware;

use App\Models\User;
use Closure;
use Extensions\SSO\App\Services\SSOConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Laravel\Passport\Passport;
use STS\FilamentImpersonate\ImpersonateManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * While SSO is enforced, ends browser sessions that were started with a password. Without this, a "remember me"
 * cookie from before the enforcement would keep password logins alive.
 */
class EnsureSSOSession
{
    private const string SESSION_KEY = 'sso.user_id';

    public function __construct(
        private readonly SSOConfig $config,
        private readonly ImpersonateManager $impersonateManager,
    ) {}

    public static function markSession(Request $request, User $user): void
    {
        $request->session()->put(self::SESSION_KEY, $user->getKey());
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->config->isEnforced()) {
            return $next($request);
        }

        $user = Auth::guard('web')->user();
        if (! $user instanceof User
            || $user->isSuperAdmin()
            || $request->session()->get(self::SESSION_KEY) === $user->getKey()
            || $this->impersonateManager->isImpersonating()) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        // The frontend calls the API with this cookie, which doesn't pass through this middleware
        Cookie::queue(Cookie::forget(Passport::cookie()));

        if ($request->expectsJson()) {
            return response()->json(['message' => __('Unauthenticated.')], 401);
        }

        return redirect()->guest(route('login'))->with('message', __('Please log in with your Moonly account.'));
    }
}
