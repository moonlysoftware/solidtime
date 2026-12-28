<script setup lang="ts">
import ActionSection from '@/Components/ActionSection.vue';
import SectionBorder from '@/Components/SectionBorder.vue';
import { PrimaryButton, SecondaryButton } from '@/packages/ui/src';
import { useGoogleCalendarConnection } from '@/utils/useGoogleCalendar';

const { connection, disconnect, isDisconnecting } = useGoogleCalendarConnection();

function connect() {
    // A full page load, since it redirects to Google
    window.location.assign('/google-calendar/connect');
}
</script>

<template>
    <div v-if="connection?.available" data-testid="google_calendar_section">
        <ActionSection>
            <template #title>Google Calendar</template>
            <template #description>
                See your events as suggestions in the calendar and add them as time entries.
            </template>
            <template #content>
                <div class="max-w-xl text-sm text-text-secondary">
                    <p v-if="connection.requires_reconnect">
                        Google no longer allows access to your calendar. Connect it again to see
                        your events.
                    </p>
                    <p v-else-if="connection.connected">
                        Connected<template v-if="connection.google_email">
                            with
                            <span class="font-medium text-text-primary">{{
                                connection.google_email
                            }}</span></template
                        >.
                    </p>
                    <p v-else>
                        Only you see your events. Access is read-only, and an event is only saved
                        when you add it as a time entry.
                    </p>
                </div>
                <div class="mt-5 flex items-center gap-3">
                    <PrimaryButton
                        v-if="!connection.connected || connection.requires_reconnect"
                        type="button"
                        @click="connect">
                        {{
                            connection.requires_reconnect
                                ? 'Reconnect Google Calendar'
                                : 'Connect Google Calendar'
                        }}
                    </PrimaryButton>
                    <SecondaryButton
                        v-if="connection.connected"
                        type="button"
                        :disabled="isDisconnecting"
                        @click="disconnect()">
                        Disconnect
                    </SecondaryButton>
                </div>
            </template>
        </ActionSection>

        <SectionBorder />
    </div>
</template>
