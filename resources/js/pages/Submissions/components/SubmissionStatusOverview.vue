<script setup lang="ts">
import { useChartTheme } from '@/components/public-forms/dashboard/charts';
import type { ApexOptions } from 'apexcharts';
import { computed } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import { STATUS_CHART_COLORS, STATUSES, type SubmissionsDashboard, type SubmissionStats, type SubmissionStatus } from '../submissions';

/**
 * Approval rate with the status split as a donut, and the four status tiles
 * that filter the list. The tiles double as the donut's legend.
 */
const props = defineProps<{
    totals: SubmissionsDashboard['totals'];
    /** Whole-table counts (deferred `stats`), shown under each tile while other filters narrow the panel. */
    overall?: SubmissionStats;
    /** The list's status filter: 'all' or one status. */
    activeStatus: string;
    /** Whether program, requirement, region or search narrow the panel. */
    scoped: boolean;
}>();

const emit = defineEmits<{ (e: 'select-status', status: 'all' | SubmissionStatus): void }>();

const { baseOptions, isDark, theme } = useChartTheme();

const palette = computed(() => STATUS_CHART_COLORS[isDark.value ? 'dark' : 'light']);
const hasData = computed(() => props.totals.total > 0);
const series = computed(() => STATUSES.map((status) => props.totals[status.toLowerCase() as 'pending' | 'approved' | 'rejected']));

const formatShare = (count: number): string => {
    if (!props.totals.total) return '—';
    const share = (count / props.totals.total) * 100;
    return `${Number.isInteger(share) ? share : share.toFixed(1)}%`;
};

const approvalRate = computed(() => (hasData.value ? `${Number(props.totals.approval_rate).toFixed(1)}%` : '—'));

const summary = computed(() =>
    hasData.value
        ? `Approval rate ${approvalRate.value}. ${STATUSES.map((status, index) => `${status} ${series.value[index]} (${formatShare(series.value[index])})`).join(', ')} of ${props.totals.total} submissions.`
        : 'No submissions to chart yet.',
);

const options = computed<ApexOptions>(() => ({
    ...baseOptions.value,
    chart: { ...baseOptions.value.chart, type: 'donut', sparkline: { enabled: true } },
    labels: [...STATUSES],
    colors: STATUSES.map((status) => palette.value[status]),
    // The gap between slices is the card surface.
    stroke: { width: 2, colors: [theme.value.surface] },
    dataLabels: { enabled: false },
    states: { hover: { filter: { type: 'darken' } }, active: { filter: { type: 'none' } } },
    plotOptions: { pie: { expandOnClick: false, donut: { size: '74%', labels: { show: false } } } },
    tooltip: {
        ...baseOptions.value.tooltip,
        fillSeriesColor: false,
        y: { formatter: (value: number) => `${value.toLocaleString()} · ${formatShare(value)}` },
    },
}));

interface Tile {
    key: 'all' | SubmissionStatus;
    label: string;
    count: number;
    overallCount?: number;
    color: string | null;
    activeClass: string;
}

const tiles = computed<Tile[]>(() => [
    {
        key: 'all',
        label: 'Total',
        count: props.totals.total,
        overallCount: props.overall?.total,
        color: null,
        activeClass: 'border-blue-500/60 bg-blue-50 ring-1 ring-blue-500/30 dark:border-blue-400/50 dark:bg-blue-500/10',
    },
    {
        key: 'Pending',
        label: 'Pending',
        count: props.totals.pending,
        overallCount: props.overall?.pending,
        color: palette.value.Pending,
        activeClass: 'border-amber-500/60 bg-amber-50 ring-1 ring-amber-500/30 dark:border-amber-400/50 dark:bg-amber-500/10',
    },
    {
        key: 'Approved',
        label: 'Approved',
        count: props.totals.approved,
        overallCount: props.overall?.approved,
        color: palette.value.Approved,
        activeClass: 'border-emerald-500/60 bg-emerald-50 ring-1 ring-emerald-500/30 dark:border-emerald-400/50 dark:bg-emerald-500/10',
    },
    {
        key: 'Rejected',
        label: 'Rejected',
        count: props.totals.rejected,
        overallCount: props.overall?.rejected,
        color: palette.value.Rejected,
        activeClass: 'border-red-500/60 bg-red-50 ring-1 ring-red-500/30 dark:border-red-400/50 dark:bg-red-500/10',
    },
]);

const isActive = (key: Tile['key']) => (key === 'all' ? props.activeStatus === 'all' : props.activeStatus === key);
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="flex items-center gap-4">
            <div class="relative h-[7.5rem] w-[7.5rem] shrink-0" role="img" :aria-label="summary">
                <VueApexCharts v-if="hasData" type="donut" height="120" width="120" :options="options" :series="series" />
                <div v-else class="h-full w-full rounded-full border-[10px] border-muted" aria-hidden="true" />
                <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center" aria-hidden="true">
                    <span class="text-xl font-bold tabular-nums leading-none tracking-tight text-foreground">{{
                        totals.total.toLocaleString()
                    }}</span>
                    <span class="mt-1 text-[10px] font-medium uppercase tracking-[0.12em] text-muted-foreground">Total</span>
                </div>
            </div>

            <div class="min-w-0">
                <p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-muted-foreground">Approval rate</p>
                <p class="mt-1 text-[2rem] font-bold tabular-nums leading-none tracking-tight text-foreground">{{ approvalRate }}</p>
                <p class="mt-1.5 text-xs leading-snug text-muted-foreground">
                    <template v-if="hasData">
                        <span class="font-semibold tabular-nums text-foreground">{{ totals.approved.toLocaleString() }}</span> of
                        <span class="tabular-nums">{{ totals.total.toLocaleString() }}</span> submissions approved
                    </template>
                    <template v-else>No submissions in this view yet</template>
                </p>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-2" role="group" aria-label="Filter the list by status">
            <button
                v-for="tile in tiles"
                :key="tile.key"
                type="button"
                class="flex min-w-0 flex-col gap-1 rounded-lg border px-3 py-2.5 text-left outline-none transition-[background-color,border-color,box-shadow,transform] duration-150 focus-visible:ring-2 focus-visible:ring-ring active:scale-[0.98] motion-reduce:transition-none motion-reduce:active:scale-100"
                :class="isActive(tile.key) ? tile.activeClass : 'border-border bg-background/60 hover:border-foreground/15 hover:bg-muted'"
                :aria-pressed="isActive(tile.key)"
                :aria-label="`${tile.label}: ${tile.count}. ${tile.key === 'all' ? 'Show every status' : `Show only ${tile.label.toLowerCase()} submissions`}`"
                @click="emit('select-status', tile.key)"
            >
                <span class="flex items-center gap-1.5 text-[11px] font-medium text-muted-foreground">
                    <span v-if="tile.color" class="h-2 w-2 shrink-0 rounded-full" :style="{ backgroundColor: tile.color }" aria-hidden="true" />
                    <span v-else class="h-2 w-2 shrink-0 rounded-full border border-muted-foreground/60" aria-hidden="true" />
                    {{ tile.label }}
                </span>
                <span class="flex items-baseline justify-between gap-2">
                    <span class="text-lg font-bold tabular-nums leading-none tracking-tight text-foreground">{{ tile.count.toLocaleString() }}</span>
                    <span v-if="tile.key !== 'all'" class="text-[11px] tabular-nums text-muted-foreground">{{ formatShare(tile.count) }}</span>
                </span>
                <span v-if="scoped && tile.overallCount !== undefined" class="truncate text-[10px] tabular-nums text-muted-foreground">
                    of {{ tile.overallCount.toLocaleString() }} overall
                </span>
            </button>
        </div>
    </div>
</template>
