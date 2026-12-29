<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Exceptions\GoogleCalendarException;
use App\Exceptions\GoogleCalendarReconnectRequiredException;
use App\Models\GoogleCalendarConnection;
use App\Models\GoogleCalendarHandledEvent;
use App\Models\TimeEntry;
use App\Models\User;
use App\Service\GoogleCalendarService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Korridor\LaravelModelValidationRules\Rules\ExistsEloquent;
use STS\FilamentImpersonate\ImpersonateManager;

/**
 * Suggests the Google Calendar events of the current user as time entries.
 *
 * These are session routes instead of API routes, so that API tokens and admins who impersonate
 * a user have no access to the calendar of the user.
 */
class GoogleCalendarController extends Controller
{
    private const string SESSION_STATE = 'google_calendar_oauth_state';

    private const int MAX_RANGE_DAYS = 62;

    public function __construct(
        private readonly GoogleCalendarService $googleCalendar,
        private readonly ImpersonateManager $impersonateManager,
    ) {}

    public function connect(Request $request): RedirectResponse
    {
        abort_unless($this->available(), 404);

        $state = Str::random(40);
        $request->session()->put(self::SESSION_STATE, $state);

        return redirect()->away($this->googleCalendar->authorizationUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless($this->available(), 404);

        $state = $request->session()->pull(self::SESSION_STATE);
        $code = $request->query('code');
        if (! is_string($state) || ! hash_equals($state, (string) $request->string('state')) || ! is_string($code)) {
            return $this->redirectToProfile('danger', __('Google Calendar was not connected. Please try again.'));
        }

        try {
            $this->googleCalendar->connect($this->user($request), $code);
        } catch (GoogleCalendarException $exception) {
            $this->logFailure($exception);

            return $this->redirectToProfile('danger', __('Google Calendar was not connected. Please try again and allow access to your calendar.'));
        }

        return $this->redirectToProfile('success', __('Google Calendar is connected. Your events now show up as suggestions in the calendar.'));
    }

    public function show(Request $request): JsonResponse
    {
        $connection = $this->available() ? $this->connection($request) : null;

        return response()->json(['data' => [
            'available' => $this->available(),
            'connected' => $connection !== null,
            'google_email' => $connection?->google_email,
            'requires_reconnect' => $connection !== null && $connection->requires_reconnect,
        ]]);
    }

    public function destroy(Request $request): JsonResponse
    {
        abort_unless($this->available(), 404);

        $connection = $this->connection($request);
        if ($connection !== null) {
            $this->googleCalendar->disconnect($connection);
        }

        return response()->json(null, 204);
    }

    /**
     * Never fails because of Google, since the calendar also has to work without the suggestions.
     */
    public function events(Request $request): JsonResponse
    {
        $data = $request->validate([
            'start' => ['required', 'date_format:Y-m-d\TH:i:s\Z'],
            'end' => ['required', 'date_format:Y-m-d\TH:i:s\Z', 'after:start'],
        ]);
        $start = Carbon::parse($data['start']);
        $end = Carbon::parse($data['end'])->min($start->copy()->addDays(self::MAX_RANGE_DAYS));

        $connection = $this->available() ? $this->connection($request) : null;
        if ($connection === null) {
            return $this->eventsResponse('not_connected');
        }

        try {
            $events = $this->googleCalendar->events($connection, $start, $end);
        } catch (GoogleCalendarReconnectRequiredException) {
            return $this->eventsResponse('requires_reconnect');
        } catch (GoogleCalendarException $exception) {
            $this->logFailure($exception);

            return $this->eventsResponse('unavailable');
        }

        $handledEventIds = GoogleCalendarHandledEvent::query()
            ->whereBelongsTo($this->user($request), 'user')
            ->whereIn('event_id', array_column($events, 'id'))
            ->pluck('event_id')
            ->all();

        return $this->eventsResponse('connected', array_values(array_filter(
            $events,
            static fn (array $event): bool => ! in_array($event['id'], $handledEventIds, true)
        )));
    }

    /**
     * Marks an event as added (with the time entry) or as dismissed (without), so that it is no longer suggested.
     */
    public function handleEvent(Request $request): JsonResponse
    {
        abort_unless($this->available(), 404);

        $user = $this->user($request);
        $data = $request->validate([
            'event_id' => ['required', 'string', 'max:1024'],
            'time_entry_id' => [
                'nullable',
                'string',
                ExistsEloquent::make(TimeEntry::class, null, function (Builder $builder) use ($user): Builder {
                    /** @var Builder<TimeEntry> $builder */
                    return $builder->whereBelongsTo($user, 'user');
                })->uuid(),
            ],
        ]);

        GoogleCalendarHandledEvent::query()->upsert(
            [[
                'id' => (new GoogleCalendarHandledEvent)->newUniqueId(),
                'user_id' => $user->getKey(),
                'event_id' => $data['event_id'],
                'time_entry_id' => $data['time_entry_id'] ?? null,
            ]],
            ['user_id', 'event_id'],
            ['time_entry_id']
        );

        return response()->json(null, 204);
    }

    private function available(): bool
    {
        return $this->googleCalendar->configured() && ! $this->impersonateManager->isImpersonating();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function connection(Request $request): ?GoogleCalendarConnection
    {
        return GoogleCalendarConnection::query()->whereBelongsTo($this->user($request), 'user')->first();
    }

    /**
     * @param  list<array{id: string, title: string, start: string, end: string}>  $events
     */
    private function eventsResponse(string $status, array $events = []): JsonResponse
    {
        return response()->json(['data' => $events, 'status' => $status]);
    }

    private function redirectToProfile(string $style, string $text): RedirectResponse
    {
        return to_route('profile.show')->with('bannerStyle', $style)->with('bannerText', $text);
    }

    private function logFailure(GoogleCalendarException $exception): void
    {
        Log::warning('Google Calendar request failed', ['reason' => $exception->getMessage()]);
    }
}
