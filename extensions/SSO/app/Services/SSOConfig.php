<?php

declare(strict_types=1);

namespace Extensions\SSO\App\Services;

use App\Enums\Role;
use App\Models\Organization;
use Illuminate\Support\Str;

class SSOConfig
{
    /**
     * Without allowed domains SSO stays off, so a forgotten setting can't let everyone at the provider in.
     */
    public function isConfigured(): bool
    {
        return $this->issuer() !== ''
            && $this->clientId() !== ''
            && $this->clientSecret() !== ''
            && config()->array('sso.allowed_email_domains') !== [];
    }

    /**
     * Independent of isConfigured(): a broken provider configuration must not turn password login back on.
     */
    public function isEnforced(): bool
    {
        return config()->boolean('sso.enforce');
    }

    public function issuer(): string
    {
        return config()->string('sso.issuer');
    }

    public function clientId(): string
    {
        return config()->string('sso.client_id');
    }

    public function clientSecret(): string
    {
        return config()->string('sso.client_secret');
    }

    /**
     * Built from APP_URL and not from the request, because it has to match the URI registered at the provider.
     */
    public function redirectUri(): string
    {
        return rtrim(config()->string('app.url'), '/').route('sso.callback', absolute: false);
    }

    public function isHttpAllowed(): bool
    {
        return config()->boolean('sso.allow_http');
    }

    public function isEmailDomainAllowed(string $email): bool
    {
        return in_array(Str::lower(Str::afterLast($email, '@')), config()->array('sso.allowed_email_domains'), true);
    }

    public function organization(): ?Organization
    {
        $id = config()->string('sso.organization_id');

        return Str::isUuid($id) ? Organization::query()->find($id) : null;
    }

    /**
     * Admin and Owner are never assigned automatically.
     */
    public function role(): ?Role
    {
        $role = Role::tryFrom(config()->string('sso.role'));

        return in_array($role, [Role::Employee, Role::Manager], true) ? $role : null;
    }
}
