<script setup lang="ts">
import { formatCents } from '@/packages/ui/src/utils/money';
import BillableRateModal from '@/packages/ui/src/BillableRateModal.vue';
import DatePicker from '@/packages/ui/src/Input/DatePicker.vue';
import PrimaryButton from '@/packages/ui/src/Buttons/PrimaryButton.vue';
import { getLocalizedDayJs } from '@/packages/ui/src/utils/time';
import { inject, ref, type ComputedRef } from 'vue';
import type { Organization } from '@/packages/api/src';

const show = defineModel('show', { default: false });
const saving = defineModel('saving', { default: false });

const organization = inject<ComputedRef<Organization>>('organization');

defineProps<{
    newBillableRate?: number | null;
    projectName: string;
    currency: string;
}>();

const emit = defineEmits<{
    submit: [];
    // First day of the new rate (YYYY-MM-DD)
    submitFrom: [date: string];
}>();

const from = ref<string | null>(getLocalizedDayJs().format());

function submitFrom() {
    if (from.value !== null) {
        emit('submitFrom', getLocalizedDayJs(from.value).format('YYYY-MM-DD'));
    }
}
</script>

<template>
    <BillableRateModal
        v-model:show="show"
        v-model:saving="saving"
        title="Update Project Billable Rate"
        @submit="$emit('submit')">
        <p class="py-1 text-center">
            The billable rate of {{ projectName }} will be updated to
            <strong>{{
                newBillableRate
                    ? formatCents(
                          newBillableRate,
                          currency,
                          organization?.currency_format,
                          organization?.currency_symbol,
                          organization?.number_format
                      )
                    : ' the default rate of the organization member'
            }}</strong
            >.
        </p>
        <p class="py-1 text-center font-semibold">From which day does the new rate apply?</p>
        <div class="flex justify-center items-center space-x-3 pt-2 pb-5">
            <div class="w-40">
                <DatePicker v-model="from"></DatePicker>
            </div>
            <PrimaryButton
                class="shrink-0"
                :class="{ 'opacity-25': saving }"
                :disabled="saving || from === null"
                @click="submitFrom">
                Apply from this day
            </PrimaryButton>
        </div>
        <p class="pb-5 text-center text-text-tertiary max-w-md mx-auto">
            Time entries before this day keep their current rate.
        </p>
        <p
            class="pt-5 pb-1 text-center font-semibold max-w-md mx-auto border-t border-card-background-separator">
            Or do you want to update all existing time entries, where the project billable rate
            applies as well?
        </p>
    </BillableRateModal>
</template>

<style scoped></style>
