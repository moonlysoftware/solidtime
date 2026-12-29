<script setup lang="ts">
import { computed } from 'vue';
import type { Organization, Project } from '@/packages/api/src';
import { formatCents } from '@/packages/ui/src/utils/money';
import { formatDateLocalized } from '@/packages/ui/src/utils/time';
import { getOrganizationCurrencyString } from '@/utils/money';
import { getProjectBillableRates } from '@/utils/projectBillableRate';

const props = defineProps<{
    project: Project;
    organization: Organization | undefined;
}>();

const plannedRates = computed(() =>
    getProjectBillableRates(props.project).planned.map((rate) => ({
        from: formatDateLocalized(rate.from, props.organization?.date_format),
        label:
            rate.billableRate === null
                ? 'Default Rate'
                : formatCents(
                      rate.billableRate,
                      getOrganizationCurrencyString(),
                      props.organization?.currency_format,
                      props.organization?.currency_symbol,
                      props.organization?.number_format
                  ),
    }))
);
</script>

<template>
    <div v-if="plannedRates.length > 0" class="text-xs text-text-secondary">
        <div v-for="rate in plannedRates" :key="rate.from" data-testid="planned_billable_rate">
            {{ rate.label }} from {{ rate.from }}
        </div>
    </div>
</template>
