<?php

namespace App\Services\Auth;

use App\Support\FilePickers;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * "Sign in with Google / Microsoft" for staff (OAuth 2.0 authorization code flow).
 * It only proves which email address the person controls; the platform then signs
 * in the staff account that already uses that email. No mail or files are read here.
 */
class CloudSignIn
{
    public const PROVIDERS = ['google', 'microsoft'];

    public static function enabled(string $provider): bool
    {
        return match ($provider) {
            'google' => FilePickers::googleSignInEnabled(),
            'microsoft' => FilePickers::microsoftSignInEnabled(),
            default => false,
        };
    }

    public static function anyEnabled(): bool
    {
        return self::enabled('google') || self::enabled('microsoft');
    }

    public function redirectUri(string $provider): string
    {
        return route('auth.cloud.callback', $provider);
    }

    public function authorizationUrl(string $provider, string $state, ?string $loginHint = null): string
    {
        $s = FilePickers::settings();
        $params = ['response_type' => 'code', 'redirect_uri' => $this->redirectUri($provider), 'state' => $state];
        if ($loginHint) {
            $params['login_hint'] = $loginHint;
        }

        return match ($provider) {
            'google' => 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($params + [
                'client_id' => $s['google_client_id'],
                'scope' => 'openid email profile',
                'prompt' => 'select_account',
            ]),
            'microsoft' => 'https://login.microsoftonline.com/'.rawurlencode(FilePickers::microsoftTenant()).'/oauth2/v2.0/authorize?'.http_build_query($params + [
                'client_id' => $s['onedrive_client_id'],
                'scope' => 'openid email profile User.Read',
                'response_mode' => 'query',
                'prompt' => 'select_account',
            ]),
        };
    }

    /**
     * Exchange the code and return the verified email address.
     *
     * Google: the account's email, only when Google marks it verified.
     * Microsoft: the user principal name. Its domain must be verified in the
     * person's Microsoft directory, unlike the editable "mail" attribute.
     *
     * @return array{email: string, name: ?string}
     */
    public function verifiedIdentity(string $provider, string $code): array
    {
        $s = FilePickers::settings();

        if ($provider === 'google') {
            $token = $this->token('https://oauth2.googleapis.com/token', [
                'client_id' => $s['google_client_id'],
                'client_secret' => FilePickers::secret('google_client_secret'),
            ], $provider, $code);
            $info = Http::withToken($token)->timeout(15)->get('https://openidconnect.googleapis.com/v1/userinfo')->throw()->json();
            if (empty($info['email']) || ! filter_var($info['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                throw new RuntimeException('Google did not confirm an email address for this account.');
            }

            return ['email' => mb_strtolower($info['email']), 'name' => $info['name'] ?? null];
        }

        $token = $this->token('https://login.microsoftonline.com/'.rawurlencode(FilePickers::microsoftTenant()).'/oauth2/v2.0/token', [
            'client_id' => $s['onedrive_client_id'],
            'client_secret' => FilePickers::secret('microsoft_client_secret'),
            'scope' => 'openid email profile User.Read',
        ], $provider, $code);
        $me = Http::withToken($token)->timeout(15)->get('https://graph.microsoft.com/v1.0/me?$select=userPrincipalName,displayName')->throw()->json();
        $upn = mb_strtolower((string) ($me['userPrincipalName'] ?? ''));
        if (! filter_var($upn, FILTER_VALIDATE_EMAIL) || str_contains($upn, '#ext#')) {
            throw new RuntimeException('Microsoft did not return a usable work email for this account.');
        }

        return ['email' => $upn, 'name' => $me['displayName'] ?? null];
    }

    private function token(string $url, array $client, string $provider, string $code): string
    {
        $response = Http::asForm()->timeout(15)->post($url, $client + [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri($provider),
        ]);
        if (! $response->successful() || ! $response->json('access_token')) {
            throw new RuntimeException('The sign-in could not be completed ('.($response->json('error_description') ?: $response->json('error') ?: 'HTTP '.$response->status()).').');
        }

        return $response->json('access_token');
    }
}
