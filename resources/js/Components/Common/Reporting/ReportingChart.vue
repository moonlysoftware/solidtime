<script setup lang="ts">
import VChart, { THEME_KEY } from 'vue-echarts';
import { computed, provide, inject, shallowRef, type ComputedRef } from 'vue';
import LinearGradient from 'zrender/lib/graphic/LinearGradient';
import { formatDate, formatReportingDuration, formatWeek } from '@/packages/ui/src/utils/time';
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
import { getBillableSplit } from '@/utils/billableSplit';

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
    return props?.groupedData?.map((el) =>
        formatDate(el.key ?? '', organization?.value?.date_format)
    );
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

// Zinc 500, distinguishable from the accent color in light and dark mode, also when color blind
const NON_BILLABLE_COLOR = '#71717a';

function formatSeconds(seconds: number) {
    return formatReportingDuration(
        seconds,
        organization?.value?.interval_format,
        organization?.value?.number_format
    );
}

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
        top: splitSeries.value ? 32 : 0,
        right: 0,
        bottom: 50,
        left: 0,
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
            margin: 16,
            fontFamily: 'Inter, sans-serif',
        },
        axisTick: {
            show: false,
        },
    },
    yAxis: {
        type: 'value',
        axisLabel: {
            show: false,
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
