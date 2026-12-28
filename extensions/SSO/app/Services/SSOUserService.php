<?php

declare(strict_types=1);

namespace Extensions\SSO\App\Services;

use App\Enums\Weekday;
use App\Exceptions\MemberCanNotBeAddedException;
use App\Models\User;
use App\Service\AppSessionService;
use App\Service\UserService;
use Extensions\SSO\App\Exceptions\SSOLoginException;
use Extensions\SSO\App\Models\SSOIdentity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/**
 * Finds, links or creates the solidtime user for the verified claims of an ID token.
 */
class SSOUserService
{
    public function __construct(
        private readonly SSOConfig $config,
        private readonly UserService $userService,
        private readonly AppSessionService $appSessionService,
    ) {}

    /**
     * @param  array<string, mixed>  $claims
     */
    public function resolveUser(array $claims, string $timezone): User
    {
        // Checked on every sign-in, also for linked users
        $email = $this->allowedEmail($claims);
        /** @var string $subject */
        $subject = $claims['sub'];

        try {
            return DB::transaction(function () use ($claims, $subject, $email, $timezone): User {
                $identity = SSOIdentity::query()
                    ->where('issuer', '=', $this->config->issuer())
                    ->where('subject', '=', $subject)
                    ->with('user')
                    ->first();
                if ($identity !== null) {
                    $this->takeOverEmail($identity->user, $email);

                    return $identity->user;
                }

                $user = $this->findUserByEmail($email);
                if ($user !== null) {
                    $this->prepareForLinking($user);
                } else {
                    $user = $this->createUser($claims, $email, $timezone);
                }

                $identity = new SSOIdentity;
                $identity->user()->associate($user);
                $identity->issuer = $this->config->issuer();
                $identity->subject = $subject;
                $identity->save();
                Log::info('SSO: user linked to the identity provider', ['user_id' => $user->getKey()]);

                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Two first sign-ins of the same person at the same time
            throw new SSOLoginException('The user was created or linked by another request', previous: $exception);
        }
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function allowedEmail(array $claims): string
    {
        $email = $claims['email'] ?? null;
        if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 255) {
            throw new SSOLoginException('The ID token has no valid email', 'Your Moonly account has no email address. Contact your administrator.');
        }
        if (($claims['email_verified'] ?? null) !== true) {
            throw new SSOLoginException('The email is not verified', 'The email address of your Moonly account is not verified. Contact your administrator.');
        }
        if (! $this->config->isEmailDomainAllowed($email)) {
            throw new SSOLoginException('The email domain is not allowed', 'Your email address is not allowed to log in here.');
        }

        return Str::lower($email);
    }

    private function findUserByEmail(string $email): ?User
    {
        return User::query()
            ->whereRaw('lower(email) = ?', [$email])
            ->where('is_placeholder', '=', false)
            ->first();
    }

    /**
     * The provider manages the email of linked users (see SSOAuthentication::canChangeEmail()).
     */
    private function takeOverEmail(User $user, string $email): void
    {
        if ($user->email === $email && $user->hasVerifiedEmail()) {
            return;
        }

        $owner = $this->findUserByEmail($email);
        if ($owner !== null && $owner->isNot($user)) {
            Log::warning('SSO: the new email of a user is already in use by another user', ['user_id' => $user->getKey()]);

            return;
        }

        $user->forceFill([
            'email' => $email,
            'email_verified_at' => now(),
            'pending_email' => null,
        ])->save();
    }

    private function prepareForLinking(User $user): void
    {
        $isLinkedToSomeoneElse = SSOIdentity::query()
            ->where('issuer', '=', $this->config->issuer())
            ->where('user_id', '=', $user->getKey())
            ->exists();
        if ($isLinkedToSomeoneElse) {
            throw new SSOLoginException(
                'The user is already linked to another subject',
                'This solidtime account is linked to a different Moonly account. Contact your administrator.',
            );
        }

        if ($user->hasVerifiedEmail()) {
            return;
        }

        // Someone else may have registered this address with a password of their own. Like a password reset of an
        // unverified account (see ResetUserPassword), claiming it ends all access that was set up before.
        app(DisableTwoFactorAuthentication::class)($user);
        $this->appSessionService->revokeAppSessions($user);
        $this->appSessionService->revokeApiTokens($user);
        $user->forceFill([
            'password' => null,
            'remember_token' => null,
            'email_verified_at' => now(),
            'pending_email' => null,
        ])->save();
        $this->appSessionService->endBrowserSessions($user);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function createUser(array $claims, string $email, string $timezone): User
    {
        $organization = $this->config->organization();
        $role = $this->config->role();
        if ($organization === null || $role === null) {
            throw new SSOLoginException(
                'No account exists and none can be created: check SSO_ORGANIZATION_ID and SSO_ROLE',
                'Account not found. Contact your administrator to get access.',
            );
        }

        $name = is_string($claims['name'] ?? null) ? trim($claims['name']) : '';

        try {
            return $this->userService->createUser(
                name: Str::limit($name !== '' ? $name : Str::before($email, '@'), 255, ''),
                email: $email,
                password: null,
                timezone: $timezone,
                weekStart: Weekday::Monday,
                currency: null,
                verifyEmail: true,
                organization: $organization,
                role: $role,
            );
        } catch (MemberCanNotBeAddedException $exception) {
            throw new SSOLoginException(
                'The new user can not be added to the organization',
                'Your account could not be created. Contact your administrator.',
                $exception,
            );
        }
    }
}
