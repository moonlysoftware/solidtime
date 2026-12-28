<?php

declare(strict_types=1);

namespace Extensions\SSO\App\Services;

use App\Models\User;
use App\Service\AuthenticationContract;
use Extensions\SSO\App\Models\SSOIdentity;

class SSOAuthentication extends AuthenticationContract
{
    public function __construct(private readonly SSOConfig $config) {}

    /**
     * Super admins keep their password, so a broken provider can't lock everyone out.
     */
    public function isPasswordLoginAllowed(User $user): bool
    {
        return ! $this->config->isEnforced() || $user->isSuperAdmin();
    }

    public function isPasswordRegistrationAllowed(): bool
    {
        return ! $this->config->isEnforced();
    }

    public function canChangeEmail(User $user): bool
    {
        return ! $this->config->isConfigured()
            || SSOIdentity::query()
                ->where('issuer', '=', $this->config->issuer())
                ->where('user_id', '=', $user->getKey())
                ->doesntExist();
    }
}
