<script setup lang="ts">
import { computed, inject, type ComputedRef } from 'vue';
import type { AggregatedTimeEntries, Organization } from '@/packages/api/src';
import { formatReportingDuration } from '@/packages/ui/src/utils/time';
import { formatCents } from '@/packages/ui/src/utils/money';
import { formatNumber } from '@/packages/ui/src/utils/number';
import UpgradeLockedValue from '@/packages/ui/src/UpgradeLockedValue.vue';
import { useBillableRatesLock } from '@/packages/ui/src/utils/useBillableRatesLock';
import { getReportingSummary } from '@/utils/reportingSummary';

const props = defineProps<{
    // Same source as the total of the table, so that both always show the same amounts
    total: AggregatedTimeEntries | undefined;
    // Grouped by day, and sub grouped by billable
    days: AggregatedTimeEntries | undefined;
    showCost: boolean;
    currency: string;
}>();

const organization = inject<ComputedRef<Organization>>('organization');
const { locked: billableRatesLocked } = useBillableRatesLock();

const summary = computed(() => getReportingSummary(props.days?.grouped_data));

function formatSeconds(seconds: number) {
    return formatReportingDuration(
        seconds,
        organization?.value?.interval_format,
        organization?.value?.number_format
    );
}

const billableHours = computed(() => {
    const percentage = formatNumber(
        Number(summary.value.billablePercentage.toFixed(2)),
        organization?.value?.number_format
    );
    return `${formatSeconds(summary.value.billableSeconds)} (${percentage}%)`;
});

const amount = computed(() =>
    formatCents(
        props.total?.cost ?? 0,
        props.currency,
        organization?.value?.currency_format,
        organization?.value?.currency_symbol,
        organization?.value?.number_format
    )
);
</script>

<template>
    <dl
        data-testid="reporting_summary"
        class="grid grid-cols-2 gap-y-4 rounded-lg border border-card-border bg-secondary py-3 sm:flex [&>div]:px-6 sm:[&>div]:flex-1 sm:[&>div+div]:border-l sm:[&>div+div]:border-card-background-separator [&_dt]:text-sm [&_dt]:text-text-tertiary [&_dd]:pt-1 [&_dd]:font-medium [&_dd]:text-text-primary">
        <div>
            <dt>Total Hours</dt>
            <dd>{{ total ? formatSeconds(total.seconds) : '--' }}</dd>
        </div>
        <div>
            <dt>Billable Hours</dt>
            <dd>{{ days ? billableHours : '--' }}</dd>
        </div>
        <div v-if="showCost">
            <dt>Amount</dt>
            <dd>
                <UpgradeLockedValue v-if="billableRatesLocked" />
                <template v-else>{{ total ? amount : '--' }}</template>
            </dd>
        </div>
        <div>
            <dt title="Average of the days with tracked time">Average Daily Hours</dt>
            <dd>{{ days ? formatSeconds(summary.averageSecondsPerDay) : '--' }}</dd>
        </div>
    </dl>
</template>
