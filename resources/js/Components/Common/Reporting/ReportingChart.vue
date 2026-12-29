<script setup lang="ts">
import VChart, { THEME_KEY } from 'vue-echarts';
import { computed, provide, inject, shallowRef, type ComputedRef } from 'vue';
import LinearGradient from 'zrender/lib/graphic/LinearGradient';
import {
    formatDate,
    formatReportingDuration,
    formatWeek,
    getDayJsInstance,
} from '@/packages/ui/src/utils/time';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import { BarChart } from 'echarts/charts';
import {
    GridComponent,
    LegendComponent,
    TitleComponent,
    TooltipComponent,
} from 'echarts/components';
import type { AggregatedTimeEntries, Organization } from '@/packages/api/src';
import { useCssVariable } from '@/packages/ui/src';
import { getBillableSplit, NON_BILLABLE_COLOR } from '@/utils/billableSplit';
import { formatAxisDuration, formatBarTotal, getDurationAxis } from '@/utils/reportingChartAxis';

use([CanvasRenderer, BarChart, TitleComponent, GridComponent, TooltipComponent, LegendComponent]);

provide(THEME_KEY, 'dark');

const organization = inject<ComputedRef<Organization>>('organization');
const chart = shallowRef(null);
type GroupedData = AggregatedTimeEntries['grouped_data'];

const props = defineProps<{
    groupedData: GroupedData;
    groupedType: string | null;
}>();

const xAxisLabels = computed(() => {
    if (props.groupedType === 'week') {
        return props?.groupedData?.map((el) => formatWeek(el.key));
    }
    return props?.groupedData?.map((el) => {
        const date = formatDate(el.key ?? '', organization?.value?.date_format);
        // On a line of its own, so that as many dates fit next to each other as before
        return props.groupedType === 'day'
            ? `${getDayJsInstance()(el.key).format('ddd')}\n${date}`
            : date;
    });
});
const accentColor = useCssVariable('--theme-color-chart');
const labelColor = useCssVariable('--color-text-secondary');
const markLineColor = useCssVariable('--color-border-secondary');
const splitLineColor = useCssVariable('--color-border-tertiary');

const seriesData = computed(() => {
    return props?.groupedData?.map((el) => {
        return {
            value: el.seconds,
            ...{
                itemStyle: {
                    borderColor: new LinearGradient(0, 0, 0, 1, [
                        {
                            offset: 0,
                            color: 'rgba(' + accentColor.value + ',0.7)',
                        },
                        {
                            offset: 1,
                            color: 'rgba(' + accentColor.value + ',0.5)',
                        },
                    ]),
                    emphasis: {
                        color: new LinearGradient(0, 0, 0, 1, [
                            {
                                offset: 0,
                                color: 'rgba(' + accentColor.value + ',0.9)',
                            },
                            {
                                offset: 1,
                                color: 'rgba(' + accentColor.value + ',0.7)',
                            },
                        ]),
                    },
                    borderRadius: [12, 12, 0, 0],
                    color: new LinearGradient(0, 0, 0, 1, [
                        {
                            offset: 0,
                            color: 'rgba(' + accentColor.value + ',0.7)',
                        },
                        {
                            offset: 1,
                            color: 'rgba(' + accentColor.value + ',0.5)',
                        },
                    ]),
                },
            },
        };
    });
});

function formatSeconds(seconds: number) {
    return formatReportingDuration(
        seconds,
        organization?.value?.interval_format,
        organization?.value?.number_format
    );
}

const totals = computed(() => props.groupedData?.map((el) => el.seconds) ?? []);
const durationAxis = computed(() => getDurationAxis(Math.max(0, ...totals.value)));

// Total above each bar. Labels that do not fit next to each other are left out.
const totalLabel = computed(() => ({
    label: {
        show: true,
        position: 'top',
        color: labelColor.value,
        fontFamily: 'Inter, sans-serif',
        fontSize: 11,
        formatter: ({ dataIndex }: { dataIndex: number }) =>
            formatBarTotal(totals.value[dataIndex] ?? 0, organization?.value?.number_format),
    },
    labelLayout: { hideOverlap: true },
}));

// Two stacked series, or null when the data has no split
const splitSeries = computed(() => {
    const split = getBillableSplit(props.groupedData);
    if (!split) return null;

    const rounded = [12, 12, 0, 0];
    return [
        {
            name: 'Billable',
            type: 'bar',
            stack: 'time',
            itemStyle: { color: `rgb(${accentColor.value})` },
            data: split.map(({ billable, nonBillable }) => ({
                value: billable,
                // Only the top of the whole bar is rounded
                itemStyle: { borderRadius: nonBillable > 0 ? 0 : rounded },
            })),
        },
        {
            name: 'Non-Billable',
            type: 'bar',
            stack: 'time',
            itemStyle: { color: NON_BILLABLE_COLOR, borderRadius: rounded },
            data: split.map(({ nonBillable }) => nonBillable),
            // The last series is the top of the stack
            ...totalLabel.value,
        },
    ];
});

type TooltipItem = { name: string; seriesName: string; marker: string; value: number };

function formatSplitTooltip(items: TooltipItem[]) {
    const total = items.reduce((sum, item) => sum + item.value, 0);
    const row = (label: string, seconds: number) =>
        `<div style="display:flex;justify-content:space-between;gap:24px"><span>${label}</span><b>${formatSeconds(seconds)}</b></div>`;
    return [
        items[0]?.name ?? '',
        ...items.map((item) => row(item.marker + item.seriesName, item.value)),
        row('Total', total),
    ].join('');
}

const option = computed(() => ({
    tooltip: splitSeries.value
        ? { trigger: 'axis', axisPointer: { type: 'none' }, formatter: formatSplitTooltip }
        : { trigger: 'item' },
    legend: {
        show: splitSeries.value !== null,
        top: 0,
        right: 0,
        icon: 'roundRect',
        itemWidth: 12,
        itemHeight: 12,
        // Hiding a part would make the bars differ from the total
        selectedMode: false,
        textStyle: {
            color: labelColor.value,
            fontFamily: 'Inter, sans-serif',
        },
    },
    grid: {
        top: splitSeries.value ? 48 : 24,
        right: 0,
        bottom: 50,
        left: 52,
    },
    backgroundColor: 'transparent',
    xAxis: {
        type: 'category',
        data: xAxisLabels.value,
        markLine: {
            lineStyle: {
                color: markLineColor.value,
                type: 'dashed',
            },
        },
        axisLine: {
            show: false,
        },
        axisLabel: {
            fontSize: 12,
            fontWeight: 400,
            color: labelColor.value,
            margin: 14,
            lineHeight: 16,
            fontFamily: 'Inter, sans-serif',
        },
        axisTick: {
            show: false,
        },
    },
    yAxis: {
        type: 'value',
        min: 0,
        ...durationAxis.value,
        axisLabel: {
            fontSize: 12,
            color: labelColor.value,
            fontFamily: 'Inter, sans-serif',
            formatter: (seconds: number) =>
                formatAxisDuration(seconds, organization?.value?.number_format),
        },
        splitLine: {
            lineStyle: {
                color: splitLineColor.value,
            },
        },
    },
    series: splitSeries.value ?? [
        {
            data: seriesData.value,
            type: 'bar',
            tooltip: {
                valueFormatter: formatSeconds,
            },
            ...totalLabel.value,
        },
    ],
}));
</script>

<template>
    <div class="w-[calc(100%-1px)]">
        <v-chart
            v-if="groupedData && groupedData?.length > 0"
            ref="chart"
            :autoresize="true"
            class="chart"
            :option="option" />
        <div v-else class="chart flex flex-col items-center justify-center">
            <p class="text-lg text-text-primary font-semibold">No time entries found</p>
            <p>Try to change the filters and time range</p>
        </div>
    </div>
</template>

<style scoped>
.chart {
    height: 300px;
    background: transparent;
}
</style>
