<?php

declare(strict_types=1);

namespace App\Service;

use App\Exceptions\GoogleCalendarException;
use App\Exceptions\GoogleCalendarReconnectRequiredException;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Read-only access to the primary Google Calendar of a user.
 */
class GoogleCalendarService
{
    public const string SCOPE_EVENTS = 'https://www.googleapis.com/auth/calendar.events.readonly';

    private const string AUTHORIZATION_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const string REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    private const string EVENTS_URL = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

    /**
     * Leaves out birthdays, working locations and out of office, which are not work to track.
     */
    private const array EVENT_TYPES = ['default', 'focusTime', 'fromGmail'];

    private const int MAX_PAGES = 5;

    private const int MAX_TITLE_LENGTH = 5000;

    public function configured(): bool
    {
        return (bool) config('services.google_calendar.client_id')
            && (bool) config('services.google_calendar.client_secret');
    }

    public function authorizationUrl(string $state): string
    {
        return self::AUTHORIZATION_URL.'?'.http_build_query([
            'client_id' => config('services.google_calendar.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email '.self::SCOPE_EVENTS,
            'state' => $state,
            // Google only returns a refresh token for offline access, and only reliably when asking for consent
            'access_type' => 'offline',
            'prompt' => 'consent',
        ]);
    }

    /**
     * Exchanges the authorization code and stores the connection, replacing an existing one.
     *
     * @throws GoogleCalendarException
     */
    public function connect(User $user, string $code): GoogleCalendarConnection
    {
        $response = $this->requestToken([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri(),
        ]);

        // Users can deselect the calendar on the consent screen of Google
        if (! in_array(self::SCOPE_EVENTS, explode(' ', (string) $response->json('scope')), true)) {
            throw new GoogleCalendarException('Access to the calendar was not granted');
        }
        $refreshToken = $response->json('refresh_token');
        if (! is_string($refreshToken) || $refreshToken === '') {
            throw new GoogleCalendarException('Google did not return a refresh token');
        }

        $connection = GoogleCalendarConnection::query()->whereBelongsTo($user, 'user')->first() ?? new GoogleCalendarConnection;
        $connection->user()->associate($user);
        $connection->google_email = $this->emailFromIdToken($response->json('id_token'));
        $connection->refresh_token = $refreshToken;
        $connection->requires_reconnect = false;
        $this->fillAccessToken($connection, $response);
        $connection->save();

        return $connection;
    }

    public function disconnect(GoogleCalendarConnection $connection): void
    {
        try {
            $this->http()->asForm()->post(self::REVOKE_URL, ['token' => $connection->refresh_token]);
        } catch (ConnectionException) {
            // The tokens are deleted here either way. The user can also remove the access in their Google account.
        }

        $connection->delete();
    }

    /**
     * Events with a start and end time that the user did not decline.
     *
     * @return list<array{id: string, title: string, start: string, end: string}>
     *
     * @throws GoogleCalendarException
     */
    public function events(GoogleCalendarConnection $connection, Carbon $start, Carbon $end): array
    {
        if ($connection->requires_reconnect) {
            throw new GoogleCalendarReconnectRequiredException('Google Calendar needs to be connected again');
        }
        if ($connection->access_token_expires_at->subMinute()->isPast()) {
            $this->refreshAccessToken($connection);
        }

        $events = [];
        $pageToken = null;
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $response = $this->requestEvents($connection, $start, $end, $pageToken);
            foreach ((array) $response->json('items') as $item) {
                $event = is_array($item) ? $this->mapEvent($item) : null;
                if ($event !== null) {
                    $events[] = $event;
                }
            }
            $pageToken = $response->json('nextPageToken');
            if (! is_string($pageToken)) {
                break;
            }
        }

        return $events;
    }

    /**
     * @throws GoogleCalendarException
     */
    private function requestEvents(GoogleCalendarConnection $connection, Carbon $start, Carbon $end, ?string $pageToken): Response
    {
        $url = self::EVENTS_URL.'?'.http_build_query(array_filter([
            'timeMin' => $start->toIso8601ZuluString(),
            'timeMax' => $end->toIso8601ZuluString(),
            // Expands recurring events
            'singleEvents' => 'true',
            'orderBy' => 'startTime',
            'maxResults' => 250,
            // Only the user, whose response is needed. Other attendees are never requested.
            'maxAttendees' => 1,
            'fields' => 'nextPageToken,items(id,status,summary,start,end,attendees(self,responseStatus))',
            'pageToken' => $pageToken,
        ], static fn (string|int|null $value): bool => $value !== null));
        foreach (self::EVENT_TYPES as $eventType) {
            // Google expects repeated parameters instead of the array syntax of PHP
            $url .= '&eventTypes='.$eventType;
        }

        $response = $this->get($connection, $url);
        if ($response->status() === 401) {
            $this->refreshAccessToken($connection);
            $response = $this->get($connection, $url);
        }
        if (! $response->successful()) {
            throw new GoogleCalendarException('Google Calendar returned HTTP '.$response->status().$this->errorReason($response->json('error.errors.0.reason')));
        }

        return $response;
    }

    /**
     * @throws GoogleCalendarException
     */
    private function get(GoogleCalendarConnection $connection, string $url): Response
    {
        try {
            return $this->http()->withToken($connection->access_token)->get($url);
        } catch (ConnectionException) {
            throw new GoogleCalendarException('Google Calendar could not be reached');
        }
    }

    /**
     * @param  array<mixed>  $item
     * @return array{id: string, title: string, start: string, end: string}|null
     */
    private function mapEvent(array $item): ?array
    {
        $id = $item['id'] ?? null;
        // All-day events have a date instead of a dateTime
        $start = $item['start']['dateTime'] ?? null;
        $end = $item['end']['dateTime'] ?? null;
        if (! is_string($id) || ! is_string($start) || ! is_string($end) || ($item['status'] ?? null) === 'cancelled') {
            return null;
        }
        foreach ($item['attendees'] ?? [] as $attendee) {
            if (($attendee['self'] ?? false) === true && ($attendee['responseStatus'] ?? null) === 'declined') {
                return null;
            }
        }
        $start = Carbon::parse($start)->utc();
        $end = Carbon::parse($end)->utc();
        if (! $end->isAfter($start)) {
            return null;
        }

        return [
            'id' => $id,
            'title' => mb_substr((string) ($item['summary'] ?? ''), 0, self::MAX_TITLE_LENGTH),
            'start' => $start->toIso8601ZuluString(),
            'end' => $end->toIso8601ZuluString(),
        ];
    }

    /**
     * @throws GoogleCalendarException
     */
    private function refreshAccessToken(GoogleCalendarConnection $connection): void
    {
        try {
            $response = $this->requestToken([
                'grant_type' => 'refresh_token',
                'refresh_token' => $connection->refresh_token,
            ]);
        } catch (GoogleCalendarReconnectRequiredException $exception) {
            $connection->requires_reconnect = true;
            $connection->save();

            throw $exception;
        }
        $this->fillAccessToken($connection, $response);
        $connection->save();
    }

    /**
     * @param  array<string, string>  $parameters
     *
     * @throws GoogleCalendarException
     */
    private function requestToken(array $parameters): Response
    {
        try {
            $response = $this->http()->asForm()->post(self::TOKEN_URL, [
                'client_id' => config('services.google_calendar.client_id'),
                'client_secret' => config('services.google_calendar.client_secret'),
                ...$parameters,
            ]);
        } catch (ConnectionException) {
            throw new GoogleCalendarException('Google could not be reached');
        }
        if ($response->json('error') === 'invalid_grant') {
            throw new GoogleCalendarReconnectRequiredException('Google no longer accepts the authorization');
        }
        $accessToken = $response->json('access_token');
        if (! $response->successful() || ! is_string($accessToken) || $accessToken === '') {
            throw new GoogleCalendarException('Google returned no access token, HTTP '.$response->status().$this->errorReason($response->json('error')));
        }

        return $response;
    }

    private function fillAccessToken(GoogleCalendarConnection $connection, Response $response): void
    {
        $connection->access_token = (string) $response->json('access_token');
        $connection->access_token_expires_at = Carbon::now()->addSeconds((int) $response->json('expires_in', 3600));
    }

    /**
     * The signature does not need to be checked, since the token comes directly from Google over TLS.
     * The address is only used to show the user which account is connected.
     */
    private function emailFromIdToken(mixed $idToken): ?string
    {
        if (! is_string($idToken)) {
            return null;
        }
        $payload = base64_decode(strtr(explode('.', $idToken)[1] ?? '', '-_', '+/'), true);
        $claims = $payload !== false ? json_decode($payload, true) : null;
        $email = is_array($claims) ? ($claims['email'] ?? null) : null;

        return is_string($email) ? $email : null;
    }

    /**
     * Only machine-readable codes, since other parts of an error can contain personal data.
     */
    private function errorReason(mixed $reason): string
    {
        return is_string($reason) && preg_match('/^\w{1,50}$/', $reason) === 1 ? ' ('.$reason.')' : '';
    }

    private function redirectUri(): string
    {
        return config('services.google_calendar.redirect_uri') ?: route('google-calendar.callback');
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->connectTimeout(2)->timeout(8);
    }
}
