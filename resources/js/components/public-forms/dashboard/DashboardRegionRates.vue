<script setup lang="ts">
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import type { DashboardResponseRate } from '@/lib/publicForms';
import { onMounted, ref } from 'vue';
import { formatCount, formatPercent, useChartTheme } from './charts';

/**
 * How much of each region has answered: a full bar is every employee of the
 * region, the filled part is those who responded, the light part those who
 * have not. The legend on top has the totals.
 */
defineProps<{
    rows: DashboardResponseRate[];
    total: DashboardResponseRate;
    label: string;
}>();

const { primary, motionLevel } = useChartTheme();

function employees(count: number): string {
    return `${formatCount(count)} ${count === 1 ? 'employee' : 'employees'}`;
}

// Bars grow in once, unless motion is reduced.
const grown = ref(motionLevel.value === 'still');
onMounted(() => requestAnimationFrame(() => (grown.value = true)));
</script>

<template>
    <div class="flex flex-col gap-3">
        <dl class="grid grid-cols-2 gap-2">
            <div class="rounded-lg border px-3 py-2">
                <dt class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                    <span class="h-2.5 w-2.5 shrink-0 rounded-sm" :style="{ backgroundColor: primary }" aria-hidden="true" /> Responded
                </dt>
                <dd class="text-sm tabular-nums">
                    <span class="font-bold text-foreground">{{ formatPercent(total.percent) }}</span>
                    <span class="text-xs text-muted-foreground"> · {{ formatCount(total.responded) }}</span>
                </dd>
            </div>
            <div class="rounded-lg border px-3 py-2">
                <dt class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                    <span
                        class="relative h-2.5 w-2.5 shrink-0 overflow-hidden rounded-sm border"
                        :style="{ borderColor: primary }"
                        aria-hidden="true"
                    >
                        <span class="absolute inset-0 opacity-20" :style="{ backgroundColor: primary }" />
                    </span>
                    No response
                </dt>
                <dd class="text-sm tabular-nums">
                    <span class="font-bold text-foreground">{{ formatPercent(total.not_responded_percent) }}</span>
                    <span class="text-xs text-muted-foreground"> · {{ formatCount(total.not_responded) }}</span>
                </dd>
            </div>
        </dl>

        <TooltipProvider :delay-duration="150">
            <div
                class="-mb-1 grid grid-cols-[minmax(5.5rem,30%)_minmax(0,1fr)] gap-3 px-1 text-[11px] font-semibold text-muted-foreground"
                aria-hidden="true"
            >
                <span>Region</span>
                <span class="flex justify-between gap-2"><span>Responded</span><span>No response</span></span>
            </div>
            <ul class="flex flex-col gap-1" :aria-label="label">
                <li v-for="row in rows" :key="row.label" class="break-inside-avoid">
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <div
                                tabindex="0"
                                class="group grid grid-cols-[minmax(5.5rem,30%)_minmax(0,1fr)] items-start gap-3 rounded-lg px-1 py-0.5 outline-none transition-colors hover:bg-muted/60 focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <span class="min-w-0">
                                    <span class="block break-words text-xs font-semibold leading-4 text-foreground">{{ row.label }}</span>
                                    <span class="block text-[11px] leading-4 text-muted-foreground">{{ employees(row.employees) }}</span>
                                </span>
                                <span class="flex min-w-0 flex-col">
                                    <span class="flex h-4 items-center" aria-hidden="true">
                                        <span class="relative h-3 w-full overflow-hidden rounded-r-[4px]">
                                            <span class="absolute inset-0 opacity-20" :style="{ backgroundColor: primary }" />
                                            <span
                                                class="absolute inset-y-0 left-0 rounded-r-[4px] group-hover:brightness-110"
                                                :class="motionLevel === 'still' ? '' : 'transition-[width] duration-700 ease-out'"
                                                :style="{
                                                    width: `${grown ? row.percent : 0}%`,
                                                    minWidth: row.responded > 0 ? '2px' : '0',
                                                    backgroundColor: primary,
                                                }"
                                            />
                                        </span>
                                    </span>
                                    <span class="flex justify-between gap-2 text-[11px] tabular-nums leading-4 text-muted-foreground">
                                        <span>
                                            <span class="sr-only">Responded: </span>
                                            <span class="text-xs font-semibold text-foreground">{{ formatPercent(row.percent) }}</span>
                                            · {{ formatCount(row.responded) }}
                                        </span>
                                        <span class="text-right">
                                            <span class="sr-only">No response: </span>
                                            {{ formatPercent(row.not_responded_percent) }} · {{ formatCount(row.not_responded) }}
                                        </span>
                                    </span>
                                </span>
                            </div>
                        </TooltipTrigger>
                        <TooltipContent side="top" class="max-w-xs">
                            <p class="text-sm font-bold">{{ row.label }}: {{ employees(row.employees) }}</p>
                            <p class="text-xs tabular-nums opacity-80">
                                Responded: {{ formatCount(row.responded) }} ({{ formatPercent(row.percent) }})<br />
                                No response: {{ formatCount(row.not_responded) }} ({{ formatPercent(row.not_responded_percent) }})
                            </p>
                        </TooltipContent>
                    </Tooltip>
                </li>
            </ul>
        </TooltipProvider>
    </div>
</template>
