<?php

namespace App\Domain\Auth;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Google sign-in with the OAuth 2.0 authorization-code flow and PKCE (S256). The profile comes from
 * Google's OpenID Connect userinfo endpoint over TLS with the fresh access token, so no ID-token
 * signature handling is needed. Only fixed Google endpoints are contacted.
 */
class GoogleOAuth
{
    private const AUTHORIZE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    public function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirectUri(): string
    {
        return (string) (config('services.google.redirect') ?: url('/auth/google/callback'));
    }

    /** @return array{url: string, state: string, verifier: string} */
    public function begin(): array
    {
        $state = Str::random(40);
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $query = [
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ];
        $domains = $this->allowedDomains();
        if (count($domains) === 1) {
            $query['hd'] = $domains[0]; // a hint only; enforced again in allows()
        }

        return ['url' => self::AUTHORIZE_URL.'?'.http_build_query($query), 'state' => $state, 'verifier' => $verifier];
    }

    /**
     * @return array{sub: string, email: string, email_verified: bool, name: string|null, hd: string|null}
     */
    public function profile(string $code, string $verifier): array
    {
        $token = Http::asForm()->acceptJson()->timeout(10)->post(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
            'code_verifier' => $verifier,
        ]);
        $accessToken = $token->json('access_token');
        if (! $token->successful() || ! is_string($accessToken) || $accessToken === '') {
            throw new RuntimeException('google_token_exchange_failed');
        }

        $info = Http::withToken($accessToken)->acceptJson()->timeout(10)->get(self::USERINFO_URL);
        $sub = $info->json('sub');
        $email = $info->json('email');
        if (! $info->successful() || ! is_string($sub) || $sub === '' || ! is_string($email) || $email === '') {
            throw new RuntimeException('google_profile_failed');
        }

        return [
            'sub' => $sub,
            'email' => Str::lower(trim($email)),
            'email_verified' => $info->json('email_verified') === true || $info->json('email_verified') === 'true',
            'name' => is_string($info->json('name')) ? mb_substr(trim($info->json('name')), 0, 255) : null,
            'hd' => is_string($info->json('hd')) ? Str::lower($info->json('hd')) : null,
        ];
    }

    /** Whether the Google account's domain is allowed (no list = every domain). */
    public function allows(array $profile): bool
    {
        $domains = $this->allowedDomains();
        if ($domains === []) {
            return true;
        }
        $emailDomain = Str::lower(Str::after($profile['email'], '@'));

        // Workspace accounts carry "hd"; it must match the email domain to count.
        return in_array($emailDomain, $domains, true) && ($profile['hd'] === null || $profile['hd'] === $emailDomain);
    }

    public function registrationAllowed(): bool
    {
        return filter_var(config('services.google.allow_registration', true), FILTER_VALIDATE_BOOL);
    }

    /** @return list<string> */
    private function allowedDomains(): array
    {
        return array_values(array_filter(array_map(
            fn (string $domain): string => Str::lower(trim($domain)),
            explode(',', (string) config('services.google.allowed_domains', '')),
        )));
    }
}
