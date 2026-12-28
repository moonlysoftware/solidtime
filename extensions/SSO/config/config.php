<?php

declare(strict_types=1);

return [

    // Issuer exactly as the provider publishes it, e.g. https://auth.example.com/realms/example
    'issuer' => rtrim(trim((string) env('SSO_ISSUER', '')), '/'),

    'client_id' => (string) env('SSO_CLIENT_ID', ''),

    'client_secret' => (string) env('SSO_CLIENT_SECRET', ''),

    // Comma-separated, exact matches only: subdomains have to be listed separately.
    'allowed_email_domains' => array_values(array_filter(array_map(
        fn (string $domain): string => strtolower(trim($domain)),
        explode(',', (string) env('SSO_ALLOWED_EMAIL_DOMAINS', '')),
    ))),

    // ID of the organization that new users join. Without it, only people who already have an account can log in.
    'organization_id' => trim((string) env('SSO_ORGANIZATION_ID', '')),

    // Role of new users: employee or manager. Any other value stops accounts from being created.
    'role' => strtolower(trim((string) env('SSO_ROLE', 'employee'))),

    // Turns off password login and password registration for everyone except super admins.
    'enforce' => filter_var(env('SSO_ENFORCE', false), FILTER_VALIDATE_BOOLEAN),

    // Only for a local test provider: accepts http:// endpoints.
    'allow_http' => filter_var(env('SSO_ALLOW_HTTP', false), FILTER_VALIDATE_BOOLEAN),

];
