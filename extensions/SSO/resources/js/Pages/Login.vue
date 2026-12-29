<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import AuthenticationCard from '@/Components/AuthenticationCard.vue';
import AuthenticationCardLogo from '@/Components/AuthenticationCardLogo.vue';
import Banner from '@/Components/Banner.vue';
import Login from '@/Pages/Auth/Login.vue';
import PrimaryButton from '@/packages/ui/src/Buttons/PrimaryButton.vue';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';

const props = defineProps<{
    canResetPassword?: boolean;
    status?: string;
    ssoUrl: string;
    ssoEnforced: boolean;
}>();

const page = usePage<{
    flash?: {
        message?: string;
    };
}>();

// The password form of the core stays hidden until someone asks for it
const showPasswordForm = ref(false);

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
    <Login v-if="showPasswordForm" :can-reset-password="canResetPassword" :status="status">
        <template #alternatives>
            <div class="mt-6 pt-6 border-t border-card-border">
                <SecondaryButton class="w-full justify-center" @click="logIn">
                    Log in with Moonly
                </SecondaryButton>
            </div>
        </template>
    </Login>

    <template v-else>
        <Head title="Log in" />

        <AuthenticationCard>
            <template #logo>
                <AuthenticationCardLogo />
            </template>

            <template #actions>
                <button
                    type="button"
                    class="py-8 text-text-secondary text-sm font-medium opacity-90 hover:opacity-100 transition"
                    @click="showPasswordForm = true">
                    {{ ssoEnforced ? 'Administrator login' : 'Log in with email and password' }}
                </button>
            </template>

            <Banner card />

            <div v-if="status" class="mb-4 font-medium text-sm text-green-400">
                {{ status }}
            </div>
            <div
                v-if="page.props.flash?.message"
                class="bg-red-400 text-black text-center w-full px-3 py-1 mb-4 rounded-lg">
                {{ page.props.flash?.message }}
            </div>

            <PrimaryButton type="button" class="w-full justify-center" @click="logIn">
                Log in with Moonly
            </PrimaryButton>
        </AuthenticationCard>
    </template>
</template>
