<script setup lang="ts">
import { computed } from 'vue';
import Login from '@/Pages/Auth/Login.vue';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';

const props = defineProps<{
    canResetPassword?: boolean;
    status?: string;
    ssoUrl: string;
    ssoEnforced: boolean;
}>();

// Like the register form, so new users start in their own timezone
const loginUrl = computed(() => {
    const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    return timezone ? `${props.ssoUrl}?timezone=${encodeURIComponent(timezone)}` : props.ssoUrl;
});

// A full page visit: the provider's login page can not be loaded through Inertia
const logIn = () => {
    window.location.href = loginUrl.value;
};
</script>

<template>
    <Login :can-reset-password="canResetPassword" :status="status">
        <template #alternatives>
            <div class="mt-6 pt-6 border-t border-card-border">
                <SecondaryButton class="w-full justify-center" @click="logIn">
                    Log in with Moonly
                </SecondaryButton>
                <p v-if="ssoEnforced" class="mt-4 text-sm text-center text-text-secondary">
                    Password login is only for administrators.
                </p>
            </div>
        </template>
    </Login>
</template>
