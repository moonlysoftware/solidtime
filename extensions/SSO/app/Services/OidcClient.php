<?php

declare(strict_types=1);

namespace Extensions\SSO\App\Services;

use Extensions\SSO\App\Exceptions\SSOLoginException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * OpenID Connect authorization code flow with PKCE, for the one configured provider.
 */
class OidcClient
{
    private const int CACHE_SECONDS = 3600;

    /** Accepted clock difference with the provider. */
    private const int LEEWAY_SECONDS = 60;

    public function __construct(private readonly SSOConfig $config) {}

    public function authorizationUrl(string $state, string $nonce, string $codeVerifier): string
    {
        $endpoint = $this->discovery()['authorization_endpoint'];

        return $endpoint.(str_contains($endpoint, '?') ? '&' : '?').http_build_query([
            'response_type' => 'code',
            'client_id' => $this->config->clientId(),
            'redirect_uri' => $this->config->redirectUri(),
            'scope' => 'openid profile email',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Exchanges the code and returns the claims of the verified ID token.
     *
     * @return array<string, mixed>
     */
    public function exchangeCode(string $code, string $codeVerifier, string $nonce): array
    {
        try {
            $idToken = Http::timeout(10)->connectTimeout(5)->withoutRedirecting()->asForm()->acceptJson()
                ->post($this->discovery()['token_endpoint'], [
                    'grant_type' => 'authorization_code',
                    'code' => $code,
                    'redirect_uri' => $this->config->redirectUri(),
                    'client_id' => $this->config->clientId(),
                    'client_secret' => $this->config->clientSecret(),
                    'code_verifier' => $codeVerifier,
                ])->throw()->json('id_token');
        } catch (ConnectionException|RequestException $exception) {
            throw new SSOLoginException('The token request failed', previous: $exception);
        }

        if (! is_string($idToken)) {
            throw new SSOLoginException('The token response has no ID token');
        }

        return $this->verifyIdToken($idToken, $nonce);
    }

    /**
     * @return array<string, mixed>
     */
    private function verifyIdToken(string $idToken, string $nonce): array
    {
        $key = $this->signingKey($idToken);

        // The leeway is global state that Passport uses as well, and the process outlives the request (Octane)
        $previousLeeway = JWT::$leeway;
        JWT::$leeway = self::LEEWAY_SECONDS;
        try {
            // Checks the signature, that the algorithm is the one of the key, and exp/nbf/iat if they are present
            $claims = get_object_vars(JWT::decode($idToken, $key));
        } catch (Throwable $exception) {
            throw new SSOLoginException('The ID token is invalid', previous: $exception);
        } finally {
            JWT::$leeway = $previousLeeway;
        }

        if (! isset($claims['exp'], $claims['iat'])) {
            throw new SSOLoginException('The ID token has no expiry or issue time');
        }
        if (($claims['iss'] ?? null) !== $this->discovery()['issuer']) {
            throw new SSOLoginException('The ID token has the wrong issuer');
        }

        $audience = (array) ($claims['aud'] ?? []);
        $authorizedParty = $claims['azp'] ?? null;
        if (! in_array($this->config->clientId(), $audience, true)
            || (count($audience) > 1 && $authorizedParty === null)
            || ($authorizedParty !== null && $authorizedParty !== $this->config->clientId())) {
            throw new SSOLoginException('The ID token is for another client');
        }

        if (! is_string($claims['nonce'] ?? null) || ! hash_equals($nonce, $claims['nonce'])) {
            throw new SSOLoginException('The ID token has the wrong nonce');
        }
        if (! is_string($claims['sub'] ?? null) || $claims['sub'] === '' || strlen($claims['sub']) > 255) {
            throw new SSOLoginException('The ID token has no valid subject');
        }

        return $claims;
    }

    private function signingKey(string $idToken): Key
    {
        $header = json_decode((string) base64_decode(strtr(explode('.', $idToken)[0], '-_', '+/'), true), true);
        $keyId = is_array($header) ? ($header['kid'] ?? null) : null;
        if (! is_string($keyId)) {
            throw new SSOLoginException('The ID token names no signing key');
        }

        // An unknown key usually means that the provider rotated its keys after they were cached
        $jwk = $this->findKey($this->jwks(), $keyId) ?? $this->findKey($this->jwks(refresh: true), $keyId);
        if ($jwk === null) {
            throw new SSOLoginException('The ID token is signed with an unknown key');
        }

        try {
            $key = JWK::parseKey($jwk, 'RS256');
        } catch (Throwable $exception) {
            throw new SSOLoginException('The signing key is invalid', previous: $exception);
        }

        return $key ?? throw new SSOLoginException('The signing key is not supported');
    }

    /**
     * @param  array<mixed>  $keys
     * @return array<mixed>|null
     */
    private function findKey(array $keys, string $keyId): ?array
    {
        foreach ($keys as $key) {
            // Only public signing keys: a symmetric key ("oct") doesn't belong in a public key set
            if (is_array($key)
                && ($key['kid'] ?? null) === $keyId
                && in_array($key['kty'] ?? null, ['RSA', 'EC', 'OKP'], true)
                && ($key['use'] ?? 'sig') === 'sig') {
                return $key;
            }
        }

        return null;
    }

    /**
     * @return array<mixed>
     */
    private function jwks(bool $refresh = false): array
    {
        $cacheKey = 'sso.jwks.'.hash('sha256', $this->config->issuer());
        $keys = $refresh ? null : Cache::get($cacheKey);
        if (is_array($keys)) {
            return $keys;
        }

        $keys = $this->getJson($this->discovery()['jwks_uri'])['keys'] ?? null;
        if (! is_array($keys)) {
            throw new SSOLoginException('The provider returned no key set');
        }
        Cache::put($cacheKey, $keys, self::CACHE_SECONDS);

        return $keys;
    }

    /**
     * @return array{issuer: string, authorization_endpoint: string, token_endpoint: string, jwks_uri: string}
     */
    private function discovery(): array
    {
        $issuer = $this->config->issuer();
        $cacheKey = 'sso.discovery.'.hash('sha256', $issuer);
        /** @var array{issuer: string, authorization_endpoint: string, token_endpoint: string, jwks_uri: string}|null $cached */
        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $this->assertSecure($issuer);
        $document = $this->getJson($issuer.'/.well-known/openid-configuration');

        $publishedIssuer = $document['issuer'] ?? null;
        if (! is_string($publishedIssuer) || rtrim($publishedIssuer, '/') !== $issuer) {
            throw new SSOLoginException('The discovery document is for another issuer');
        }

        $discovery = [
            'issuer' => $publishedIssuer,
            'authorization_endpoint' => $this->assertSecure($document['authorization_endpoint'] ?? null),
            'token_endpoint' => $this->assertSecure($document['token_endpoint'] ?? null),
            'jwks_uri' => $this->assertSecure($document['jwks_uri'] ?? null),
        ];
        Cache::put($cacheKey, $discovery, self::CACHE_SECONDS);

        return $discovery;
    }

    private function assertSecure(mixed $url): string
    {
        if (! is_string($url)
            || ! (str_starts_with($url, 'https://') || ($this->config->isHttpAllowed() && str_starts_with($url, 'http://')))) {
            throw new SSOLoginException('The provider has a missing or insecure endpoint');
        }

        return $url;
    }

    /**
     * @return array<mixed>
     */
    private function getJson(string $url): array
    {
        try {
            $json = Http::timeout(10)->connectTimeout(5)->withoutRedirecting()->acceptJson()->get($url)->throw()->json();
        } catch (ConnectionException|RequestException $exception) {
            throw new SSOLoginException('The provider could not be reached', previous: $exception);
        }

        return is_array($json) ? $json : throw new SSOLoginException('The provider returned no JSON object');
    }
}
