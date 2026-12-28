# SSO extension

Lets people log in to solidtime with their Moonly account through OpenID Connect (Keycloak). This is
Moonly's own code. It is unrelated to upstream's private `solidtime-io/extension-sso`, but it uses the
same hooks in the core: `App\Service\AuthenticationContract`, `UserService::createUser()` and the slots
of `resources/js/Pages/Auth/Login.vue`.

The extension does nothing until it is both enabled and configured:

- `php artisan module:enable SSO` enables it. `.github/workflows/build-moonly.yml` does this for the image.
- `php artisan migrate` creates its table, `sso_identities`.
- The environment variables below configure it.

## Environment variables

| Variable | Required | Meaning |
|---|---|---|
| `SSO_ISSUER` | yes | Issuer URL, for Keycloak `https://<host>/realms/<realm>` |
| `SSO_CLIENT_ID` | yes | Client ID |
| `SSO_CLIENT_SECRET` | yes | Client secret |
| `SSO_ALLOWED_EMAIL_DOMAINS` | yes | Comma-separated. Exact matches, so list subdomains separately |
| `SSO_ORGANIZATION_ID` | no | ID of the organization new users join. Without it no accounts are created |
| `SSO_ROLE` | no | `employee` (default) or `manager`. With any other value no accounts are created |
| `SSO_ENFORCE` | no | `true` turns off passwords for everyone except super admins |
| `SSO_ALLOW_HTTP` | no | `true` accepts `http://` endpoints. Only for a local test provider |

If one of the required variables is missing, the button is hidden and the SSO routes return 404.
`APP_URL` must be the public URL. The redirect URI to register is `<APP_URL>/sso/moonly/callback`.

## Who gets in

The provider must send a verified email in an allowed domain, on every login. Then, in this order:

1. The person (issuer and `sub`) is already linked: that user logs in. A changed email is taken over.
2. A user with the same email exists: it is linked. Its organizations, roles and password stay as they are.
   If solidtime never verified that email, someone else may have registered it, so its password,
   two-factor authentication, sessions and tokens are removed first.
3. Otherwise a user without a password is created in the configured organization.

Users who turned on two-factor authentication in solidtime still have to enter their code.

SSO logins are not remembered: after `SESSION_LIFETIME` minutes without activity the provider is asked again.

## Enforcement

With `SSO_ENFORCE=true`, password login, password registration and password reset only work for the
addresses in `SUPER_ADMINS`. Browser sessions that others started with a password end at their next page load.
Enforcement also applies if the provider is misconfigured, so make sure a super admin has a working
password before turning it on.

## API tokens and apps

The desktop app and other OAuth clients log in through the browser, so they use SSO without changes.
SSO and `SSO_ENFORCE` do not revoke existing API tokens or app logins, and users can still create API tokens.
Disabling someone at the provider therefore only stops new logins. When someone leaves, also deactivate them
on the Members page of the organization, which removes their access to its data.

## Unlinking

`php artisan sso:unlink someone@example.com` removes a link, for example after the person was recreated at the
provider and got a new `sub`. The next SSO login links the account again by email.

## Development

`vendor/autoload.php` is written by hand and belongs in the repository: `extensions/extensions_autoload.php`
loads that path for every extension.

```bash
php artisan test extensions/SSO/tests
vendor/bin/phpstan analyse --memory-limit=2G -c extensions/SSO/phpstan.neon
```
