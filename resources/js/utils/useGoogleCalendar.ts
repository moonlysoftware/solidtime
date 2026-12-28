import axios from 'axios';
import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query';
import { computed, watch, type Ref } from 'vue';
import type { Dayjs } from 'dayjs';
import type { CalendarSuggestion } from '@/packages/ui/src/FullCalendar/suggestionTypes';
import { getExpandedCalendarDateRange } from '@/utils/useTimeEntriesCalendarQuery';
import { useNotificationsStore } from '@/utils/notification';

const EVENTS_QUERY_KEY = ['googleCalendar', 'events'] as const;
const CONNECTION_QUERY_KEY = ['googleCalendar', 'connection'] as const;

interface GoogleCalendarEvent {
    id: string;
    title: string;
    start: string;
    end: string;
}

interface GoogleCalendarEventsResponse {
    data: GoogleCalendarEvent[];
    status: 'connected' | 'not_connected' | 'requires_reconnect' | 'unavailable';
}

export interface GoogleCalendarConnection {
    available: boolean;
    connected: boolean;
    google_email: string | null;
    requires_reconnect: boolean;
}

export function toCalendarSuggestion(event: GoogleCalendarEvent): CalendarSuggestion {
    return {
        id: event.id,
        start: event.start,
        end: event.end,
        description: event.title,
        hint: 'From Google Calendar',
        billable: false,
    };
}

/**
 * Google Calendar events around the visible dates that were not added or dismissed yet.
 * Failures are silent, since the calendar also has to work without Google.
 */
export function useGoogleCalendarSuggestions(
    calendarStart: Ref<Dayjs | undefined>,
    calendarEnd: Ref<Dayjs | undefined>
) {
    const queryClient = useQueryClient();
    const { addNotification, handleApiRequestNotifications } = useNotificationsStore();

    const range = computed(() =>
        calendarStart.value && calendarEnd.value
            ? getExpandedCalendarDateRange(calendarStart.value, calendarEnd.value)
            : null
    );

    const { data } = useQuery<GoogleCalendarEventsResponse>({
        queryKey: computed(() => [...EVENTS_QUERY_KEY, range.value]),
        enabled: computed(() => range.value !== null),
        placeholderData: (previousData) => previousData,
        queryFn: async () =>
            (
                await axios.get<GoogleCalendarEventsResponse>('/google-calendar/events', {
                    params: range.value,
                })
            ).data,
        staleTime: 1000 * 60,
        retry: false,
    });

    watch(
        () => data.value?.status,
        (status) => {
            if (status === 'requires_reconnect') {
                addNotification(
                    'error',
                    'Google Calendar is disconnected',
                    'Connect it again in your profile settings to see your events.'
                );
            }
        }
    );

    const suggestions = computed(() => (data.value?.data ?? []).map(toCalendarSuggestion));

    /** Without a time entry the event is dismissed. */
    async function markAsHandled(suggestion: CalendarSuggestion, timeEntryId?: string) {
        try {
            await handleApiRequestNotifications(
                () =>
                    axios.post('/google-calendar/handled-events', {
                        event_id: suggestion.id,
                        time_entry_id: timeEntryId ?? null,
                    }),
                undefined,
                'Failed to update the suggestion'
            );
        } catch {
            // The notification is already shown, and the event stays visible as a suggestion
            return;
        }
        queryClient.setQueriesData<GoogleCalendarEventsResponse>(
            { queryKey: EVENTS_QUERY_KEY },
            (response) =>
                response && {
                    ...response,
                    data: response.data.filter((event) => event.id !== suggestion.id),
                }
        );
    }

    /** An event is suggested again after its time entry was deleted. */
    function refreshSuggestions() {
        queryClient.invalidateQueries({ queryKey: EVENTS_QUERY_KEY });
    }

    return { suggestions, markAsHandled, refreshSuggestions };
}

export function useGoogleCalendarConnection() {
    const queryClient = useQueryClient();
    const { handleApiRequestNotifications } = useNotificationsStore();

    const { data: connection } = useQuery<GoogleCalendarConnection>({
        queryKey: CONNECTION_QUERY_KEY,
        queryFn: async () =>
            (await axios.get<{ data: GoogleCalendarConnection }>('/google-calendar/connection'))
                .data.data,
    });

    const { mutate: disconnect, isPending: isDisconnecting } = useMutation({
        mutationFn: () =>
            handleApiRequestNotifications(
                () => axios.delete('/google-calendar/connection'),
                'Google Calendar disconnected',
                'Failed to disconnect Google Calendar'
            ),
        onSuccess: () => queryClient.invalidateQueries({ queryKey: ['googleCalendar'] }),
    });

    return { connection, disconnect, isDisconnecting };
}
