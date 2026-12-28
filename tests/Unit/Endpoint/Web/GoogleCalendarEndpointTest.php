<?php

declare(strict_types=1);

namespace Tests\Unit\Endpoint\Web;

use App\Http\Controllers\Web\GoogleCalendarController;
use App\Models\GoogleCalendarConnection;
use App\Models\GoogleCalendarHandledEvent;
use App\Models\TimeEntry;
use App\Models\User;
use App\Service\GoogleCalendarService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use STS\FilamentImpersonate\ImpersonateManager;

#[CoversClass(GoogleCalendarController::class)]
#[CoversClass(GoogleCalendarService::class)]
#[CoversClass(GoogleCalendarConnection::class)]
#[CoversClass(GoogleCalendarHandledEvent::class)]
class GoogleCalendarEndpointTest extends EndpointTestAbstract
{
    private const string EVENTS_PATH = '/google-calendar/events?start=2026-12-07T00:00:00Z&end=2026-12-14T00:00:00Z';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Config::set('services.google_calendar.client_id', 'test-client-id');
        Config::set('services.google_calendar.client_secret', 'test-client-secret');
        Config::set('services.google_calendar.redirect_uri', null);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function event(string $id, array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'status' => 'confirmed',
            'summary' => 'Meeting '.$id,
            'start' => ['dateTime' => '2026-12-10T10:00:00+01:00'],
            'end' => ['dateTime' => '2026-12-10T11:00:00+01:00'],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function tokenResponse(array $overrides = []): array
    {
        return array_merge([
            'access_token' => 'new-access-token',
            'refresh_token' => 'new-refresh-token',
            'expires_in' => 3600,
            'scope' => 'openid email '.GoogleCalendarService::SCOPE_EVENTS,
            'id_token' => 'header.'.rtrim(strtr(base64_encode('{"email":"user@example.com"}'), '+/', '-_'), '=').'.signature',
        ], $overrides);
    }

    public function test_all_routes_require_authentication(): void
    {
        $this->get('/google-calendar/connect')->assertRedirect(route('login'));
        $this->get('/google-calendar/callback')->assertRedirect(route('login'));
        $this->getJson('/google-calendar/connection')->assertUnauthorized();
        $this->deleteJson('/google-calendar/connection')->assertUnauthorized();
        $this->getJson(self::EVENTS_PATH)->assertUnauthorized();
        $this->postJson('/google-calendar/handled-events')->assertUnauthorized();
    }

    public function test_feature_is_not_available_without_configuration(): void
    {
        // Arrange
        Config::set('services.google_calendar.client_id', null);
        $user = User::factory()->create();
        GoogleCalendarConnection::factory()->forUser($user)->create();
        $this->actingAs($user);

        // Act & Assert
        $this->getJson('/google-calendar/connection')->assertOk()->assertJsonPath('data.available', false);
        $this->getJson(self::EVENTS_PATH)->assertOk()->assertExactJson(['data' => [], 'status' => 'not_connected']);
        $this->get('/google-calendar/connect')->assertNotFound();
        $this->get('/google-calendar/callback')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_admin_who_impersonates_a_user_has_no_access_to_the_calendar(): void
    {
        // Arrange
        $user = User::factory()->create();
        GoogleCalendarConnection::factory()->forUser($user)->create();
        $this->mock(ImpersonateManager::class, function (MockInterface $mock): void {
            $mock->shouldReceive('isImpersonating')->andReturn(true);
        });
        $this->actingAs($user);

        // Act & Assert
        $this->getJson('/google-calendar/connection')->assertOk()
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.google_email', null);
        $this->getJson(self::EVENTS_PATH)->assertOk()->assertExactJson(['data' => [], 'status' => 'not_connected']);
        $this->get('/google-calendar/connect')->assertNotFound();
        $this->deleteJson('/google-calendar/connection')->assertNotFound();
        $this->postJson('/google-calendar/handled-events', ['event_id' => 'a'])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_connect_redirects_to_google_with_read_only_access(): void
    {
        // Arrange
        $this->actingAs(User::factory()->create());

        // Act
        $response = $this->get('/google-calendar/connect');

        // Assert
        $response->assertRedirect();
        $url = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('openid email https://www.googleapis.com/auth/calendar.events.readonly', $query['scope']);
        $this->assertSame(route('google-calendar.callback'), $query['redirect_uri']);
        $this->assertSame('offline', $query['access_type']);
        $this->assertSame(session('google_calendar_oauth_state'), $query['state']);
        $this->assertStringNotContainsString('test-client-secret', $url);
    }

    public function test_callback_stores_the_connection_with_encrypted_tokens(): void
    {
        // Arrange
        Http::fake(['https://oauth2.googleapis.com/token' => Http::response($this->tokenResponse())]);
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['google_calendar_oauth_state' => 'state']);

        // Act
        $response = $this->get('/google-calendar/callback?state=state&code=code');

        // Assert
        $response->assertRedirect(route('profile.show'));
        $response->assertSessionHas('bannerStyle', 'success');
        $connection = GoogleCalendarConnection::query()->whereBelongsTo($user, 'user')->sole();
        $this->assertSame('user@example.com', $connection->google_email);
        $this->assertSame('new-refresh-token', $connection->refresh_token);
        $stored = DB::table('google_calendar_connections')->first();
        $this->assertStringNotContainsString('new-refresh-token', $stored->refresh_token);
        $this->assertStringNotContainsString('new-access-token', $stored->access_token);
        Http::assertSent(fn (Request $request): bool => $request['code'] === 'code' && $request['grant_type'] === 'authorization_code');
    }

    public function test_callback_replaces_a_connection_that_requires_a_reconnect(): void
    {
        // Arrange
        Http::fake(['https://oauth2.googleapis.com/token' => Http::response($this->tokenResponse())]);
        $user = User::factory()->create();
        GoogleCalendarConnection::factory()->forUser($user)->requiresReconnect()->create();
        $this->actingAs($user)->withSession(['google_calendar_oauth_state' => 'state']);

        // Act
        $this->get('/google-calendar/callback?state=state&code=code');

        // Assert
        $connection = GoogleCalendarConnection::query()->whereBelongsTo($user, 'user')->sole();
        $this->assertFalse($connection->requires_reconnect);
        $this->assertSame('new-refresh-token', $connection->refresh_token);
    }

    public function test_callback_does_not_connect_with_a_wrong_or_missing_state(): void
    {
        // Arrange
        $this->actingAs(User::factory()->create());

        // Act & Assert
        $this->get('/google-calendar/callback?code=code')->assertSessionHas('bannerStyle', 'danger');
        $this->withSession(['google_calendar_oauth_state' => 'state'])
            ->get('/google-calendar/callback?state=other&code=code')
            ->assertSessionHas('bannerStyle', 'danger');
        Http::assertNothingSent();
        $this->assertDatabaseCount('google_calendar_connections', 0);
    }

    public function test_callback_does_not_connect_when_the_user_did_not_grant_access_to_the_calendar(): void
    {
        // Arrange
        Http::fake(['https://oauth2.googleapis.com/token' => Http::response($this->tokenResponse(['scope' => 'openid email']))]);
        $this->actingAs(User::factory()->create())->withSession(['google_calendar_oauth_state' => 'state']);

        // Act
        $response = $this->get('/google-calendar/callback?state=state&code=code');

        // Assert
        $response->assertSessionHas('bannerStyle', 'danger');
        $this->assertDatabaseCount('google_calendar_connections', 0);
    }

    public function test_events_returns_only_events_that_can_be_tracked(): void
    {
        // Arrange
        Http::fake(['https://www.googleapis.com/calendar/v3/*' => Http::response(['items' => [
            $this->event('meeting'),
            $this->event('all-day', ['start' => ['date' => '2026-12-10'], 'end' => ['date' => '2026-12-11']]),
            $this->event('declined', ['attendees' => [['self' => true, 'responseStatus' => 'declined']]]),
            $this->event('unanswered', ['attendees' => [['self' => true, 'responseStatus' => 'needsAction']]]),
            $this->event('cancelled', ['status' => 'cancelled']),
            $this->event('no-duration', ['end' => ['dateTime' => '2026-12-10T10:00:00+01:00']]),
        ]])]);
        $user = User::factory()->create();
        GoogleCalendarConnection::factory()->forUser($user)->create();
        $this->actingAs($user);

        // Act
        $response = $this->getJson(self::EVENTS_PATH);

        // Assert
        $response->assertOk();
        $response->assertJsonPath('status', 'connected');
        $this->assertSame(['meeting', 'unanswered'], $response->json('data.*.id'));
        $this->assertSame([
            'id' => 'meeting',
            'title' => 'Meeting meeting',
            'start' => '2026-12-10T09:00:00Z',
            'end' => '2026-12-10T10:00:00Z',
        ], $response->json('data.0'));
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer test-access-token')
            && str_contains($request->url(), 'timeMin=2026-12-07T00%3A00%3A00Z')
            && str_contains($request->url(), '&eventTypes=default&eventTypes=focusTime&eventTypes=fromGmail'));
    }

    public function test_events_follows_pages(): void
    {
        // Arrange
        Http::fake(['https://www.googleapis.com/calendar/v3/*' => Http::sequence()
            ->push(['items' => [$this->event('first')], 'nextPageToken' => 'page-2'])
            ->push(['items' => [$this->event('second')]])]);
        $user = User::factory()->create();
        GoogleCalendarConnection::factory()->forUser($user)->create();
        $this->actingAs($user);

        // Act
        $response = $this->getJson(self::EVENTS_PATH);

        // Assert
        $this->assertSame(['first', 'second'], $response->json('data.*.id'));
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'pageToken=page-2'));
    }

    public function test_events_uses_only_the_connection_and_handled_events_of_the_user(): void
    {
        // Arrange
        Http::fake(['https://www.googleapis.com/calendar/v3/*' => Http::response(['items' => [$this->event('a'), $this->event('b')]])]);
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        GoogleCalendarConnection::factory()->forUser($user)->create();
        $this->actingAs($otherUser)->getJson(self::EVENTS_PATH)->assertExactJson(['data' => [], 'status' => 'not_connected']);
        $this->actingAs($otherUser)->postJson('/google-calendar/handled-events', ['event_id' => 'a'])->assertNoContent();
        $this->actingAs($user)->postJson('/google-calendar/handled-events', ['event_id' => 'b'])->assertNoContent();

        // Act
        $response = $this->actingAs($user)->getJson(self::EVENTS_PATH);

        // Assert
        $this->assertSame(['a'], $response->json('data.*.id'));
    }

    public function test_events_refreshes_an_expired_access_token(): void
    {
        // Arrange
        Http::fake([
            // Google returns no new refresh token here
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'new-access-token', 'expires_in' => 3600]),
            'https://www.googleapis.com/calendar/v3/*' => Http::response(['items' => [$this->event('a')]]),
        ]);
        $user = User::factory()->create();
        $connection = GoogleCalendarConnection::factory()->forUser($user)->expired()->create();
        $this->actingAs($user);

        // Act
        $response = $this->getJson(self::EVENTS_PATH);

        // Assert
        $response->assertJsonPath('status', 'connected');
        $connection->refresh();
        $this->assertSame('new-access-token', $connection->access_token);
        $this->assertSame('test-refresh-token', $connection->refresh_token);
        $this->assertTrue($connection->access_token_expires_at->isFuture());
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer new-access-token'));
    }

    public function test_events_asks_to_reconnect_when_google_revoked_the_access(): void
    {
        // Arrange
        Http::fake([
            'https://www.googleapis.com/calendar/v3/*' => Http::response([], 401),
            'https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400),
        ]);
        $user = User::factory()->create();
        GoogleCalendarConnection::factory()->forUser($user)->create();
        $this->actingAs($user);

        // Act & Assert
        $this->getJson(self::EVENTS_PATH)->assertOk()->assertExactJson(['data' => [], 'status' => 'requires_reconnect']);
        $this->getJson('/google-calendar/connection')->assertJsonPath('data.requires_reconnect', true);
        // Google is not asked again until the user reconnects
        $this->getJson(self::EVENTS_PATH)->assertJsonPath('status', 'requires_reconnect');
        Http::assertSentCount(2);
    }

    public function test_events_does_not_fail_when_google_is_unavailable(): void
    {
        // Arrange
        Http::fakeSequence('https://www.googleapis.com/calendar/v3/*')
            ->push([], 503)
            ->pushFailedConnection();
        $user = User::factory()->create();
        GoogleCalendarConnection::factory()->forUser($user)->create();
        $this->actingAs($user);

        // Act & Assert
        $this->getJson(self::EVENTS_PATH)->assertOk()->assertExactJson(['data' => [], 'status' => 'unavailable']);
        $this->getJson(self::EVENTS_PATH)->assertOk()->assertExactJson(['data' => [], 'status' => 'unavailable']);
    }

    public function test_events_validates_the_range(): void
    {
        // Arrange
        $this->actingAs(User::factory()->create());

        // Act
        $response = $this->getJson('/google-calendar/events?start=2026-12-14T00:00:00Z&end=2026-12-07T00:00:00Z');

        // Assert
        $response->assertJsonValidationErrors('end');
    }

    public function test_added_event_is_suggested_again_after_the_time_entry_was_deleted(): void
    {
        // Arrange
        Http::fake(['https://www.googleapis.com/calendar/v3/*' => Http::response(['items' => [$this->event('a')]])]);
        $data = $this->createUserWithPermission();
        GoogleCalendarConnection::factory()->forUser($data->user)->create();
        $timeEntry = TimeEntry::factory()->forOrganization($data->organization)->forMember($data->member)->create();
        $this->actingAs($data->user);
        // Dismissed before it was added
        $this->postJson('/google-calendar/handled-events', ['event_id' => 'a'])->assertNoContent();
        $this->postJson('/google-calendar/handled-events', ['event_id' => 'a', 'time_entry_id' => $timeEntry->getKey()])->assertNoContent();
        $this->getJson(self::EVENTS_PATH)->assertJsonCount(0, 'data');

        // Act
        $timeEntry->delete();

        // Assert
        $this->getJson(self::EVENTS_PATH)->assertJsonCount(1, 'data');
    }

    public function test_handled_event_can_not_use_the_time_entry_of_another_user(): void
    {
        // Arrange
        $data = $this->createUserWithPermission();
        $timeEntry = TimeEntry::factory()->forOrganization($data->organization)->forMember($data->ownerMember)->create();
        $this->actingAs($data->user);

        // Act & Assert
        $this->postJson('/google-calendar/handled-events', ['event_id' => 'a', 'time_entry_id' => $timeEntry->getKey()])
            ->assertJsonValidationErrors('time_entry_id');
        $this->postJson('/google-calendar/handled-events', ['event_id' => 'a', 'time_entry_id' => Str::uuid()->toString()])
            ->assertJsonValidationErrors('time_entry_id');
        $this->assertDatabaseCount('google_calendar_handled_events', 0);
    }

    public function test_disconnect_revokes_the_access_and_deletes_the_tokens(): void
    {
        // Arrange
        Http::fake(['https://oauth2.googleapis.com/revoke' => Http::response()]);
        $user = User::factory()->create();
        GoogleCalendarConnection::factory()->forUser($user)->create();
        $otherConnection = GoogleCalendarConnection::factory()->create();
        $this->actingAs($user);

        // Act
        $response = $this->deleteJson('/google-calendar/connection');

        // Assert
        $response->assertNoContent();
        $this->assertSame([$otherConnection->getKey()], GoogleCalendarConnection::query()->pluck('id')->all());
        Http::assertSent(fn (Request $request): bool => $request['token'] === 'test-refresh-token');
    }

    public function test_disconnect_deletes_the_tokens_when_google_is_unavailable(): void
    {
        // Arrange
        Http::fake(['https://oauth2.googleapis.com/revoke' => Http::failedConnection()]);
        $user = User::factory()->create();
        GoogleCalendarConnection::factory()->forUser($user)->create();
        $this->actingAs($user);

        // Act & Assert
        $this->deleteJson('/google-calendar/connection')->assertNoContent();
        $this->assertDatabaseCount('google_calendar_connections', 0);
    }

    public function test_deleting_a_user_deletes_the_connection(): void
    {
        // Arrange
        $connection = GoogleCalendarConnection::factory()->create();

        // Act
        $connection->user->delete();

        // Assert
        $this->assertDatabaseCount('google_calendar_connections', 0);
    }
}
