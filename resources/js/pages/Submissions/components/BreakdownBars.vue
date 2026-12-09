<script setup lang="ts">
import { useChartTheme } from '@/components/public-forms/dashboard/charts';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { ChevronDown } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { STATUS_CHART_COLORS } from '../submissions';

/**
 * Compact horizontal bars that filter the list on click. Without `total` a
 * bar is the pending count (longest = most); with it the bar is the total,
 * and its amber part the pending share.
 */
const props = withDefaults(
    defineProps<{
        rows: { value: string; label: string; pending: number; total?: number }[];
        /** The list filter's current value, highlighted when it matches a row. */
        activeValue: string;
        label: string;
        emptyText: string;
        /** Rows shown before "Show all"; 0 shows every row. */
        maxVisible?: number;
    }>(),
    { maxVisible: 0 },
);

const emit = defineEmits<{ (e: 'select', value: string): void }>();

const { isDark } = useChartTheme();
const pendingColor = computed(() => STATUS_CHART_COLORS[isDark.value ? 'dark' : 'light'].Pending);

const hasTotals = computed(() => props.rows.some((row) => row.total !== undefined));
const longest = computed(() => Math.max(1, ...props.rows.map((row) => (hasTotals.value ? (row.total ?? 0) : row.pending))));

const expanded = ref(false);
const visibleRows = computed(() => (props.maxVisible && !expanded.value ? props.rows.slice(0, props.maxVisible) : props.rows));
const hiddenCount = computed(() => (props.maxVisible ? Math.max(0, props.rows.length - props.maxVisible) : 0));

const widthOf = (count: number): string => `${(count / longest.value) * 100}%`;

const describe = (row: { label: string; pending: number; total?: number }): string =>
    row.total !== undefined ? `${row.label}: ${row.pending} pending of ${row.total} submissions` : `${row.label}: ${row.pending} pending`;
</script>

<template>
    <div class="flex flex-col gap-1">
        <p v-if="!rows.length" class="rounded-lg border border-dashed px-3 py-4 text-center text-xs text-muted-foreground">{{ emptyText }}</p>

        <ul v-else class="flex flex-col gap-0.5" :aria-label="label">
            <li v-for="row in visibleRows" :key="row.value">
                <Tooltip>
                    <TooltipTrigger as-child>
                        <button
                            type="button"
                            class="w-full rounded-lg px-2 py-1.5 text-left outline-none transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-ring"
                            :class="activeValue === row.value ? 'bg-blue-50 ring-1 ring-blue-500/30 dark:bg-blue-500/10' : 'hover:bg-muted'"
                            :aria-pressed="activeValue === row.value"
                            :aria-label="`${describe(row)}. Filter the list`"
                            @click="emit('select', row.value)"
                        >
                            <span class="flex items-baseline justify-between gap-3">
                                <span
                                    class="min-w-0 truncate text-xs font-medium"
                                    :class="activeValue === row.value ? 'text-blue-700 dark:text-blue-300' : 'text-foreground'"
                                >
                                    {{ row.label }}
                                </span>
                                <span class="shrink-0 text-[11px] tabular-nums text-muted-foreground">
                                    <span class="font-semibold text-foreground">{{ row.pending.toLocaleString() }}</span> pending
                                    <template v-if="row.total !== undefined"> · {{ row.total.toLocaleString() }}</template>
                                </span>
                            </span>
                            <span class="relative mt-1.5 block h-1.5 overflow-hidden rounded-full bg-muted" aria-hidden="true">
                                <span
                                    v-if="row.total !== undefined"
                                    class="absolute inset-y-0 left-0 rounded-full bg-slate-300 transition-[width] duration-200 motion-reduce:transition-none dark:bg-slate-600"
                                    :style="{ width: widthOf(row.total) }"
                                />
                                <span
                                    class="absolute inset-y-0 left-0 rounded-full transition-[width] duration-200 motion-reduce:transition-none"
                                    :style="{ width: widthOf(row.pending), minWidth: row.pending > 0 ? '3px' : '0', backgroundColor: pendingColor }"
                                />
                            </span>
                        </button>
                    </TooltipTrigger>
                    <TooltipContent side="left" class="max-w-xs text-xs">
                        <p class="font-semibold">{{ row.label }}</p>
                        <p class="tabular-nums opacity-80">
                            {{ row.pending.toLocaleString() }} pending<template v-if="row.total !== undefined">
                                of {{ row.total.toLocaleString() }} submissions</template
                            >
                        </p>
                    </TooltipContent>
                </Tooltip>
            </li>
        </ul>

        <div v-if="rows.length && hasTotals" class="flex items-center gap-3 px-2 pt-1 text-[10px] text-muted-foreground" aria-hidden="true">
            <span class="inline-flex items-center gap-1"
                ><span class="h-1.5 w-3 rounded-full" :style="{ backgroundColor: pendingColor }" /> Pending</span
            >
            <span class="inline-flex items-center gap-1"><span class="h-1.5 w-3 rounded-full bg-slate-300 dark:bg-slate-600" /> Total</span>
        </div>

        <button
            v-if="hiddenCount"
            type="button"
            class="mt-0.5 inline-flex items-center justify-center gap-1 self-start rounded-md px-2 py-1 text-[11px] font-medium text-blue-700 outline-none transition-colors hover:bg-blue-50 focus-visible:ring-2 focus-visible:ring-ring dark:text-blue-300 dark:hover:bg-blue-500/10"
            :aria-expanded="expanded"
            @click="expanded = !expanded"
        >
            <ChevronDown class="h-3.5 w-3.5 transition-transform motion-reduce:transition-none" :class="expanded ? 'rotate-180' : ''" />
            {{ expanded ? 'Show fewer' : `Show all ${rows.length}` }}
        </button>
    </div>
</template>
