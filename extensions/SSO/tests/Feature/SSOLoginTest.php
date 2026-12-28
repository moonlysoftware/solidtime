<?php

declare(strict_types=1);

namespace Extensions\SSO\Tests\Feature;

use App\Enums\Role;
use App\Models\Member;
use App\Models\Organization;
use App\Models\User;
use Extensions\SSO\App\Http\Controllers\SSOController;
use Extensions\SSO\App\Http\Middleware\EnsureSSOSession;
use Extensions\SSO\App\Models\SSOIdentity;
use Extensions\SSO\App\Providers\SSOServiceProvider;
use Extensions\SSO\App\Services\OidcClient;
use Extensions\SSO\App\Services\SSOAuthentication;
use Extensions\SSO\App\Services\SSOUserService;
use Firebase\JWT\JWT;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Application;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PragmaRX\Google2FA\Google2FA;
use STS\FilamentImpersonate\ImpersonateManager;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCaseWithDatabase;

#[CoversClass(SSOController::class)]
#[CoversClass(EnsureSSOSession::class)]
#[CoversClass(OidcClient::class)]
#[CoversClass(SSOAuthentication::class)]
#[CoversClass(SSOUserService::class)]
class SSOLoginTest extends TestCaseWithDatabase
{
    private const string ISSUER = 'https://idp.test/realms/moonly';

    private const string CLIENT_ID = 'solidtime';

    private const string FAILED = 'Logging in with Moonly failed. Please try again.';

    private static ?OpenSSLAsymmetricKey $signingKey = null;

    private static ?OpenSSLAsymmetricKey $otherKey = null;

    private Organization $organization;

    private string $publishedKeyId = 'key-1';

    /**
     * The tests also run where the extension is not enabled, like in upstream's PHPUnit workflow.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $app->register(SSOServiceProvider::class);
        // Laravel does this once after booting, so it missed the routes that were just added
        $app->make('router')->getRoutes()->refreshNameLookups();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        // The database may have been migrated by a test of the core, which doesn't know the extension.
        // This runs in the transaction of the test, so it is rolled back.
        if (! Schema::hasTable('sso_identities')) {
            $this->artisan('migrate', [
                '--path' => dirname(__DIR__, 2).'/database/migrations',
                '--realpath' => true,
            ])->assertSuccessful();
        }

        $this->organization = Organization::factory()->withOwner(User::factory()->create())->create();
        Config::set('app.url', 'https://time.test');
        Config::set('auth.super_admins', ['boss@moonly.test']);
        Config::set('sso', [
            'issuer' => self::ISSUER,
            'client_id' => self::CLIENT_ID,
            'client_secret' => 'secret',
            'allowed_email_domains' => ['moonly.test'],
            'organization_id' => $this->organization->getKey(),
            'role' => 'employee',
            'enforce' => false,
            'allow_http' => false,
        ]);
    }

    private static function signingKey(): OpenSSLAsymmetricKey
    {
        return self::$signingKey ??= openssl_pkey_new(['private_key_bits' => 2048]);
    }

    private static function otherKey(): OpenSSLAsymmetricKey
    {
        return self::$otherKey ??= openssl_pkey_new(['private_key_bits' => 2048]);
    }

    /**
     * Fakes the provider, starts a login and returns the claims the provider would put in the ID token.
     *
     * @return array<string, mixed>
     */
    private function startLogin(string $query = ''): array
    {
        $this->get('/sso/moonly/redirect'.$query)->assertRedirect();

        return [
            'iss' => self::ISSUER,
            'aud' => self::CLIENT_ID,
            'azp' => self::CLIENT_ID,
            'sub' => 'subject-1',
            'iat' => time(),
            'exp' => time() + 300,
            'nonce' => session('sso.request.nonce'),
            'email' => 'Jane@moonly.test',
            'email_verified' => true,
            'name' => 'Jane Doe',
        ];
    }

    /**
     * @param  array<string, mixed>  $discovery
     */
    private function fakeProvider(array $discovery = []): void
    {
        Http::fake([
            self::ISSUER.'/.well-known/openid-configuration' => Http::response(array_merge([
                'issuer' => self::ISSUER,
                'authorization_endpoint' => self::ISSUER.'/auth',
                'token_endpoint' => self::ISSUER.'/token',
                'jwks_uri' => self::ISSUER.'/certs',
            ], $discovery)),
            self::ISSUER.'/certs' => function () {
                $rsa = openssl_pkey_get_details(self::signingKey())['rsa'];
                $encode = fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');

                return Http::response(['keys' => [
                    ['kid' => 'enc', 'kty' => 'RSA', 'alg' => 'RSA-OAEP', 'use' => 'enc', 'n' => $encode($rsa['n']), 'e' => $encode($rsa['e'])],
                    ['kid' => $this->publishedKeyId, 'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'n' => $encode($rsa['n']), 'e' => $encode($rsa['e'])],
                ]]);
            },
        ]);
    }

    /**
     * @param  array<string, mixed>  $claims
     * @return TestResponse<Response>
     */
    private function finishLogin(array $claims, ?string $idToken = null, ?string $state = null): TestResponse
    {
        $idToken ??= JWT::encode($claims, self::signingKey(), 'RS256', 'key-1');
        Http::fake([self::ISSUER.'/token' => Http::response(['id_token' => $idToken])]);

        return $this->get('/sso/moonly/callback?'.http_build_query([
            'code' => 'the-code',
            'state' => $state ?? session('sso.request.state'),
        ]));
    }

    /**
     * @param  array<string, mixed>  $claims
     * @return TestResponse<Response>
     */
    private function logInWithSSO(array $claims = []): TestResponse
    {
        $this->fakeProvider();

        return $this->finishLogin(array_merge($this->startLogin(), $claims));
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function assertRefused(TestResponse $response, string $message = self::FAILED): void
    {
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('message', $message);
        $this->assertGuest('web');
        $this->assertSame(0, SSOIdentity::query()->count());
        $this->assertFalse(User::query()->where('email', 'jane@moonly.test')->exists());
    }

    private function linkedUser(string $subject = 'subject-1', string $email = 'jane@moonly.test'): User
    {
        $user = User::factory()->create(['email' => $email]);
        $identity = new SSOIdentity;
        $identity->user()->associate($user);
        $identity->issuer = self::ISSUER;
        $identity->subject = $subject;
        $identity->save();

        return $user;
    }

    public function test_redirect_sends_the_user_to_the_provider_with_state_nonce_and_pkce(): void
    {
        $this->fakeProvider();

        $response = $this->get('/sso/moonly/redirect');

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith(self::ISSUER.'/auth?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame([
            'response_type' => 'code',
            'client_id' => self::CLIENT_ID,
            'redirect_uri' => 'https://time.test/sso/moonly/callback',
            'scope' => 'openid profile email',
            'state' => session('sso.request.state'),
            'nonce' => session('sso.request.nonce'),
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', session('sso.request.code_verifier'), true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], $query);
    }

    public function test_first_login_creates_a_user_without_password_in_the_configured_organization(): void
    {
        $this->fakeProvider();

        $response = $this->finishLogin($this->startLogin('?timezone=Europe/Brussels'));

        $response->assertRedirect('/dashboard');
        $user = User::query()->where('email', 'jane@moonly.test')->firstOrFail();
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame('Jane Doe', $user->name);
        $this->assertSame('Europe/Brussels', $user->timezone);
        $this->assertNull($user->password);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame($this->organization->getKey(), $user->current_team_id);
        $member = Member::query()->where('user_id', $user->getKey())->sole();
        $this->assertSame($this->organization->getKey(), $member->organization_id);
        $this->assertSame(Role::Employee->value, $member->role);
        $identity = SSOIdentity::query()->sole();
        $this->assertSame($user->getKey(), $identity->user_id);
        $this->assertSame('subject-1', $identity->subject);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::ISSUER.'/token'
            && $request['code'] === 'the-code'
            && $request['client_secret'] === 'secret'
            && $request['redirect_uri'] === 'https://time.test/sso/moonly/callback'
            && strlen($request['code_verifier']) === 64);
        $this->get('/dashboard')->assertOk();
    }

    public function test_new_users_get_the_manager_role_if_that_is_configured(): void
    {
        Config::set('sso.role', 'manager');

        $this->logInWithSSO()->assertRedirect('/dashboard');

        $user = User::query()->where('email', 'jane@moonly.test')->firstOrFail();
        $this->assertSame(Role::Manager->value, Member::query()->where('user_id', $user->getKey())->sole()->role);
    }

    #[TestWith(['admin'])]
    #[TestWith(['owner'])]
    #[TestWith(['placeholder'])]
    #[TestWith(['nonsense'])]
    public function test_no_user_is_created_with_any_other_role(string $role): void
    {
        Config::set('sso.role', $role);

        $this->assertRefused($this->logInWithSSO(), 'Account not found. Contact your administrator to get access.');
    }

    #[TestWith([''])]
    #[TestWith(['not-a-uuid'])]
    #[TestWith(['2f0ff9a4-8a0c-4a53-9d2c-0d9ab7a0a001'])]
    public function test_no_user_is_created_without_an_existing_organization(string $organizationId): void
    {
        Config::set('sso.organization_id', $organizationId);

        $this->assertRefused($this->logInWithSSO(), 'Account not found. Contact your administrator to get access.');
    }

    public function test_an_existing_verified_user_is_linked_by_email_and_keeps_memberships_and_password(): void
    {
        $data = $this->createUserWithRole(Role::Admin);
        $data->user->forceFill(['email' => 'jane@moonly.test'])->save();
        $password = $data->user->password;

        $this->logInWithSSO()->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($data->user, 'web');
        $this->assertSame($data->user->getKey(), SSOIdentity::query()->sole()->user_id);
        $this->assertSame($password, $data->user->fresh()->password);
        $this->assertSame([$data->organization->getKey()], $data->user->fresh()->organizations->modelKeys());
        $this->assertSame(Role::Admin->value, $data->member->fresh()->role);
    }

    public function test_linking_an_unverified_account_removes_the_access_of_whoever_registered_it(): void
    {
        $user = User::factory()->unverified()->create([
            'email' => 'jane@moonly.test',
            'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
            'two_factor_recovery_codes' => encrypt(json_encode(['code'])),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->logInWithSSO()->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user, 'web');
        $user->refresh();
        $this->assertNull($user->password);
        $this->assertNull($user->two_factor_secret);
        $this->assertNotNull($user->sessions_invalidated_at);
        $this->assertTrue($user->hasVerifiedEmail());
    }

    public function test_a_linked_user_is_found_by_subject_and_takes_over_the_new_email(): void
    {
        $user = $this->linkedUser();

        $this->logInWithSSO(['email' => 'jane.new@moonly.test'])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame('jane.new@moonly.test', $user->fresh()->email);
        $this->assertSame(1, SSOIdentity::query()->count());
    }

    public function test_a_linked_user_keeps_the_old_email_if_the_new_one_belongs_to_someone_else(): void
    {
        $user = $this->linkedUser();
        $other = User::factory()->create(['email' => 'other@moonly.test']);

        $this->logInWithSSO(['email' => 'other@moonly.test'])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame('jane@moonly.test', $user->fresh()->email);
        $this->assertSame('other@moonly.test', $other->fresh()->email);
    }

    public function test_an_account_linked_to_another_subject_is_not_linked_again(): void
    {
        $this->linkedUser(subject: 'someone-else');

        $response = $this->logInWithSSO();

        $response->assertSessionHas('message', 'This solidtime account is linked to a different Moonly account. Contact your administrator.');
        $this->assertGuest('web');
        $this->assertSame('someone-else', SSOIdentity::query()->sole()->subject);
    }

    public function test_the_email_domain_is_also_checked_for_linked_users(): void
    {
        $this->linkedUser();

        $response = $this->logInWithSSO(['email' => 'jane@elsewhere.test']);

        $response->assertSessionHas('message', 'Your email address is not allowed to log in here.');
        $this->assertGuest('web');
    }

    public function test_users_with_two_factor_authentication_still_need_their_code(): void
    {
        $secret = (new Google2FA)->generateSecretKey();
        $user = User::factory()->create([
            'email' => 'jane@moonly.test',
            'two_factor_secret' => encrypt($secret),
            'two_factor_recovery_codes' => encrypt(json_encode(['code'])),
            'two_factor_confirmed_at' => now(),
        ]);
        Config::set('sso.enforce', true);

        $this->logInWithSSO()->assertRedirect(route('two-factor.login'));

        $this->assertGuest('web');
        $this->post('/two-factor-challenge', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->get('/user/profile')->assertOk();
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1?: string}>
     */
    public static function refusedClaims(): array
    {
        return [
            'wrong issuer' => [['iss' => 'https://evil.test/realms/moonly']],
            'wrong audience' => [['aud' => 'another-client']],
            'several audiences without authorized party' => [['aud' => ['solidtime', 'another-client'], 'azp' => null]],
            'other authorized party' => [['azp' => 'another-client']],
            'wrong nonce' => [['nonce' => 'wrong']],
            'no nonce' => [['nonce' => null]],
            'expired' => [['iat' => 1000, 'exp' => 2000]],
            'no expiry' => [['exp' => null]],
            'issued in the future' => [['iat' => 99999999999, 'exp' => 99999999999]],
            'no subject' => [['sub' => null]],
            'empty subject' => [['sub' => '']],
            'no email' => [['email' => null], 'Your Moonly account has no email address. Contact your administrator.'],
            'email not verified' => [['email_verified' => false], 'The email address of your Moonly account is not verified. Contact your administrator.'],
            'email verification unknown' => [['email_verified' => null], 'The email address of your Moonly account is not verified. Contact your administrator.'],
            'other domain' => [['email' => 'jane@example.com'], 'Your email address is not allowed to log in here.'],
            'subdomain' => [['email' => 'jane@sub.moonly.test'], 'Your email address is not allowed to log in here.'],
            'domain as suffix' => [['email' => 'jane@evilmoonly.test'], 'Your email address is not allowed to log in here.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    #[DataProvider('refusedClaims')]
    public function test_login_is_refused_for_wrong_claims(array $claims, string $message = self::FAILED): void
    {
        $this->assertRefused($this->logInWithSSO($claims), $message);
    }

    public function test_login_is_refused_with_an_unverified_email_even_if_an_account_exists(): void
    {
        User::factory()->create(['email' => 'jane@moonly.test']);

        $this->logInWithSSO(['email_verified' => false]);

        $this->assertGuest('web');
        $this->assertSame(0, SSOIdentity::query()->count());
    }

    public function test_login_is_refused_if_the_token_is_signed_with_another_key(): void
    {
        $this->fakeProvider();
        $claims = $this->startLogin();

        $this->assertRefused($this->finishLogin($claims, JWT::encode($claims, self::otherKey(), 'RS256', 'key-1')));
    }

    public function test_login_is_refused_if_the_token_is_signed_with_the_public_key_as_shared_secret(): void
    {
        $this->fakeProvider();
        $claims = $this->startLogin();
        $publicKey = openssl_pkey_get_details(self::signingKey())['key'];

        $this->assertRefused($this->finishLogin($claims, JWT::encode($claims, $publicKey, 'HS256', 'key-1')));
    }

    public function test_login_is_refused_if_the_token_is_not_signed(): void
    {
        $this->fakeProvider();
        $claims = $this->startLogin();
        $encode = fn (array $value): string => rtrim(strtr(base64_encode((string) json_encode($value)), '+/', '-_'), '=');

        $this->assertRefused($this->finishLogin($claims, $encode(['alg' => 'none', 'kid' => 'key-1']).'.'.$encode($claims).'.'));
    }

    public function test_login_is_refused_if_the_token_names_an_encryption_key(): void
    {
        $this->fakeProvider();
        $claims = $this->startLogin();

        $this->assertRefused($this->finishLogin($claims, JWT::encode($claims, self::signingKey(), 'RS256', 'enc')));
    }

    public function test_keys_are_fetched_again_after_the_provider_rotated_them(): void
    {
        $this->fakeProvider();
        Cache::put('sso.jwks.'.hash('sha256', self::ISSUER), [['kid' => 'old', 'kty' => 'RSA']], 3600);

        $this->finishLogin($this->startLogin())->assertRedirect('/dashboard');

        $this->assertAuthenticated('web');
    }

    public function test_login_is_refused_with_a_wrong_state(): void
    {
        $this->fakeProvider();
        $claims = $this->startLogin();

        $this->assertRefused($this->finishLogin($claims, state: 'wrong'));
        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::ISSUER.'/token');
    }

    public function test_login_is_refused_if_it_was_not_started_in_this_session(): void
    {
        $this->fakeProvider();

        $this->assertRefused($this->get('/sso/moonly/callback?code=the-code&state='));
        Http::assertNothingSent();
    }

    public function test_a_state_can_not_be_used_twice(): void
    {
        $this->fakeProvider();
        $claims = $this->startLogin();
        $state = session('sso.request.state');
        $this->finishLogin($claims)->assertRedirect('/dashboard');
        $this->post('/logout');

        $this->finishLogin($claims, state: $state)->assertSessionHas('message', self::FAILED);

        $this->assertGuest('web');
    }

    public function test_login_is_refused_if_the_user_cancels_at_the_provider(): void
    {
        $this->fakeProvider();
        $this->startLogin();

        $this->assertRefused($this->get('/sso/moonly/callback?error=access_denied&state='.session('sso.request.state')));
    }

    public function test_login_is_refused_if_the_provider_rejects_the_code(): void
    {
        $this->fakeProvider();
        $this->startLogin();
        Http::fake([self::ISSUER.'/token' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->assertRefused($this->get('/sso/moonly/callback?code=bad&state='.session('sso.request.state')));
    }

    public function test_redirect_fails_gracefully_if_the_provider_is_down(): void
    {
        Http::fake([self::ISSUER.'/*' => Http::response('', 503)]);

        $this->assertRefused($this->get('/sso/moonly/redirect'));
    }

    /**
     * @param  array<string, mixed>  $discovery
     */
    #[TestWith([['issuer' => 'https://evil.test']])]
    #[TestWith([['token_endpoint' => 'http://idp.test/token']])]
    #[TestWith([['jwks_uri' => null]])]
    public function test_redirect_refuses_a_wrong_discovery_document(array $discovery): void
    {
        $this->fakeProvider($discovery);

        $this->assertRefused($this->get('/sso/moonly/redirect'));
    }

    #[TestWith(['issuer', ''])]
    #[TestWith(['client_id', ''])]
    #[TestWith(['client_secret', ''])]
    #[TestWith(['allowed_email_domains', []])]
    public function test_sso_is_off_if_a_setting_is_missing(string $setting, mixed $value): void
    {
        Config::set('sso.'.$setting, $value);

        $this->get('/sso/moonly/redirect')->assertNotFound();
        $this->get('/sso/moonly/callback')->assertNotFound();
        $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page->component('Auth/Login'));
    }

    public function test_login_page_offers_sso(): void
    {
        $this->get('/login')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('SSO::Login', false)
            ->where('ssoUrl', '/sso/moonly/redirect')
            ->where('ssoEnforced', false)
            ->where('canResetPassword', true));
    }

    public function test_user_returns_to_the_page_that_required_the_login(): void
    {
        // The desktop app and browser extension open such a page (/oauth/authorize) in the browser
        $this->get('/reporting')->assertRedirect(route('login'));

        $this->logInWithSSO()->assertRedirect('/reporting');
    }

    public function test_password_login_and_registration_keep_working_without_enforcement(): void
    {
        $user = $this->linkedUser();
        Config::set('app.enable_registration', 'on');

        $this->get('/register')->assertOk();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user, 'web');
        $this->get('/user/profile')->assertOk();
    }

    public function test_enforcement_refuses_password_login_except_for_super_admins(): void
    {
        Config::set('sso.enforce', true);
        $user = User::factory()->create(['email' => 'jane@moonly.test']);
        $superAdmin = User::factory()->create(['email' => 'boss@moonly.test']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest('web');

        $this->post('/login', ['email' => $superAdmin->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($superAdmin, 'web');
        $this->get('/user/profile')->assertOk();
    }

    public function test_enforcement_also_applies_if_the_provider_is_not_configured(): void
    {
        Config::set('sso.enforce', true);
        Config::set('sso.issuer', '');
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');

        $this->assertGuest('web');
    }

    public function test_enforcement_refuses_password_registration(): void
    {
        Config::set('sso.enforce', true);
        Config::set('app.enable_registration', 'on');

        $this->get('/register')->assertRedirect(route('login'));
        $this->post('/register', [
            'name' => 'Jane',
            'email' => 'jane@moonly.test',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'terms' => true,
        ])->assertSessionHasErrors('email');

        $this->assertFalse(User::query()->where('email', 'jane@moonly.test')->exists());
    }

    public function test_enforcement_sends_password_reset_links_only_to_super_admins(): void
    {
        Notification::fake();
        Config::set('sso.enforce', true);
        $user = User::factory()->create(['email' => 'jane@moonly.test']);
        $superAdmin = User::factory()->create(['email' => 'boss@moonly.test']);

        $this->post('/forgot-password', ['email' => $user->email]);
        $this->post('/forgot-password', ['email' => $superAdmin->email]);

        Notification::assertNotSentTo($user, ResetPassword::class);
        Notification::assertSentTo($superAdmin, ResetPassword::class);
    }

    public function test_enforcement_ends_sessions_that_were_started_with_a_password(): void
    {
        $user = User::factory()->create(['email' => 'jane@moonly.test']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/user/profile')->assertOk();
        Config::set('sso.enforce', true);

        $response = $this->get('/user/profile');

        $response->assertRedirect(route('login'));
        $response->assertCookieExpired('laravel_token');
        $this->assertGuest('web');
    }

    public function test_enforcement_keeps_sso_sessions(): void
    {
        Config::set('sso.enforce', true);

        $this->logInWithSSO()->assertRedirect('/dashboard');

        $this->get('/user/profile')->assertOk();
    }

    public function test_enforcement_lets_super_admins_impersonate_users(): void
    {
        Config::set('sso.enforce', true);

        $this->actingAs(User::factory()->create(), 'web')
            ->withSession([ImpersonateManager::SESSION_KEY => 'some-admin'])
            ->get('/user/profile')
            ->assertOk();
    }

    public function test_linked_users_can_not_change_their_email(): void
    {
        $authentication = app(SSOAuthentication::class);

        $this->assertFalse($authentication->canChangeEmail($this->linkedUser()));
        $this->assertTrue($authentication->canChangeEmail(User::factory()->create()));
    }

    public function test_unlink_command_removes_only_the_link(): void
    {
        $user = $this->linkedUser();

        $this->artisan('sso:unlink', ['email' => 'JANE@moonly.test'])->assertSuccessful();

        $this->assertSame(0, SSOIdentity::query()->count());
        $this->assertNotNull($user->fresh());
        $this->artisan('sso:unlink', ['email' => 'nobody@moonly.test'])->assertFailed();
    }
}
