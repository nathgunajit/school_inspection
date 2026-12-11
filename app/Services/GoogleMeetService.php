<?php

namespace App\Services;

use App\Models\VideoCallSetting;
use App\Models\VskCall;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * 09-12-2026 (user request "Google Meet link created automatically"): makes a Google Meet for a video call through the
 * Google Meet REST API (spaces.create, access type OPEN: whoever has the link joins without knocking, so nobody waits
 * for the organiser), as the one Google account the State Admin connects on Video Call Settings (OAuth, offline access).
 * Plain HTTP (Laravel Http client), no Google SDK. No school data is sent to Google.
 */
class GoogleMeetService
{
    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    public const SPACES_URL = 'https://meet.googleapis.com/v2/spaces';

    /** Meet spaces made by this app, plus the account's email to show which account is connected. */
    public const SCOPES = 'openid email https://www.googleapis.com/auth/meetings.space.created';

    public const TOKEN_CACHE_KEY = 'google-meet.access-token';

    private function setting(): VideoCallSetting
    {
        return VideoCallSetting::current();
    }

    /** The OAuth client is entered (client ID + secret). */
    public function configured(): bool
    {
        $s = $this->setting();

        return filled($s->google_client_id) && filled($s->google_client_secret);
    }

    /** A Google account is connected: Meet links are made automatically. */
    public function connected(): bool
    {
        return $this->configured() && filled($this->setting()->google_refresh_token);
    }

    /** The address to enter in Google Cloud as the OAuth client's "Authorized redirect URI". */
    public function redirectUri(): string
    {
        return route('admin.video-call-settings.google.callback');
    }

    public function authUrl(string $state): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => $this->setting()->google_client_id, 'redirect_uri' => $this->redirectUri(), 'response_type' => 'code',
            'scope' => self::SCOPES, 'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true', 'state' => $state,
        ]);
    }

    /**
     * The code from Google's consent screen → refresh token and the account's email.
     *
     * @return array{refresh_token: string, account: ?string}
     */
    public function exchangeCode(string $code): array
    {
        $s = $this->setting();
        $r = Http::asForm()->timeout(15)->post(self::TOKEN_URL, [
            'code' => $code, 'client_id' => $s->google_client_id, 'client_secret' => $s->google_client_secret,
            'redirect_uri' => $this->redirectUri(), 'grant_type' => 'authorization_code',
        ]);
        if (! $r->successful() || ! $r->json('refresh_token')) {
            throw new RuntimeException('Google did not return a refresh token ('.($r->json('error_description') ?: $r->json('error') ?: 'HTTP '.$r->status()).').');
        }
        if ($r->json('access_token')) {
            Cache::put(self::TOKEN_CACHE_KEY, $r->json('access_token'), max(60, (int) $r->json('expires_in', 3600) - 300));
        }

        return ['refresh_token' => $r->json('refresh_token'), 'account' => $this->emailFromIdToken((string) $r->json('id_token'))];
    }

    /** A short-lived access token from the refresh token, cached until 5 minutes before it ends. */
    public function accessToken(): string
    {
        if ($t = Cache::get(self::TOKEN_CACHE_KEY)) {
            return $t;
        }
        $s = $this->setting();
        $r = Http::asForm()->timeout(15)->post(self::TOKEN_URL, [
            'client_id' => $s->google_client_id, 'client_secret' => $s->google_client_secret,
            'refresh_token' => $s->google_refresh_token, 'grant_type' => 'refresh_token',
        ]);
        if (! $r->successful() || ! ($t = $r->json('access_token'))) {
            throw new RuntimeException('Google sign-in expired or was removed ('.($r->json('error') ?: 'HTTP '.$r->status()).'). Connect the Google account again on Video Call Settings.');
        }
        Cache::put(self::TOKEN_CACHE_KEY, $t, max(60, (int) $r->json('expires_in', 3600) - 300));

        return $t;
    }

    /**
     * A new Meet for a call: an OPEN space (no knocking); when the account may not make open spaces (some Workspace
     * policies), a normal one.
     *
     * @return array{url: string, space: string}
     */
    public function createSpace(): array
    {
        $token = $this->accessToken();
        $r = Http::withToken($token)->acceptJson()->timeout(15)->post(self::SPACES_URL, ['config' => ['accessType' => 'OPEN']]);
        if ($r->status() === 400 || $r->status() === 403) {
            $r = Http::withToken($token)->acceptJson()->timeout(15)->post(self::SPACES_URL, (object) []);
        }
        if ($r->status() === 401) {
            Cache::forget(self::TOKEN_CACHE_KEY);
        }
        $url = strtolower(rtrim((string) $r->json('meetingUri'), '/'));
        if (! $r->successful() || ! preg_match(VskCall::MEET_URL_PATTERN, $url)) {
            throw new RuntimeException('Google did not make the Meet ('.($r->json('error.message') ?: 'HTTP '.$r->status()).').');
        }

        return ['url' => $url, 'space' => mb_substr((string) $r->json('name'), 0, 100)];
    }

    /** Forget the account: the refresh token is revoked at Google (best effort). */
    public function revoke(): void
    {
        $token = $this->setting()->google_refresh_token;
        Cache::forget(self::TOKEN_CACHE_KEY);
        if ($token) {
            try {
                Http::asForm()->timeout(10)->post(self::REVOKE_URL, ['token' => $token]);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    private function emailFromIdToken(string $jwt): ?string
    {
        $parts = explode('.', $jwt);
        if (count($parts) < 2) {
            return null;
        }
        $payload = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);

        return is_array($payload) && is_string($payload['email'] ?? null) ? mb_substr($payload['email'], 0, 200) : null;
    }
}
