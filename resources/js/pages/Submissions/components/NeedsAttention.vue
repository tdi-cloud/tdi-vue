<script setup lang="ts">
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { AlarmClockMinus, ChevronRight, Hourglass, Inbox, Info } from 'lucide-vue-next';
import { computed } from 'vue';
import { formatDate, type SubmissionsDashboard } from '../submissions';

/**
 * Pending, late and the oldest wait. Pending and the oldest wait filter the
 * list to Pending; "late" is not a list filter, so it only informs.
 */
const props = defineProps<{
    attention: SubmissionsDashboard['attention'];
    activeStatus: string;
}>();

const emit = defineEmits<{ (e: 'select-pending'): void }>();

const pendingActive = computed(() => props.activeStatus === 'Pending');

const oldestDays = computed(() => props.attention.oldest_pending_days);

const oldestLabel = computed(() => {
    if (oldestDays.value === null) return '—';
    if (oldestDays.value === 0) return 'Today';
    return `${oldestDays.value} ${oldestDays.value === 1 ? 'day' : 'days'}`;
});

// The longer the wait, the stronger the color: under a week neutral, then amber, a month or more red.
const oldestTone = computed(() => {
    const days = oldestDays.value ?? 0;
    if (days >= 30) return 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300';
    if (days >= 7) return 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300';
    return 'bg-slate-100 text-slate-600 dark:bg-slate-500/15 dark:text-slate-300';
});

const rowClass =
    'group flex w-full items-center gap-3 rounded-lg px-2.5 py-2 text-left outline-none transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-ring';
</script>

<template>
    <ul class="flex flex-col gap-1" aria-label="Needs attention">
        <li>
            <button
                type="button"
                :class="[rowClass, pendingActive ? 'bg-amber-100/70 dark:bg-amber-500/15' : 'hover:bg-amber-100/50 dark:hover:bg-amber-500/10']"
                :aria-pressed="pendingActive"
                :aria-label="`${attention.pending} awaiting review. Show pending submissions`"
                @click="emit('select-pending')"
            >
                <span
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300"
                >
                    <Inbox class="h-4 w-4" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-lg font-bold tabular-nums leading-none text-foreground">{{ attention.pending.toLocaleString() }}</span>
                    <span class="mt-0.5 block text-xs text-muted-foreground">Awaiting review</span>
                </span>
                <ChevronRight
                    class="h-4 w-4 shrink-0 text-muted-foreground/60 transition-transform group-hover:translate-x-0.5 motion-reduce:transition-none"
                />
            </button>
        </li>

        <li>
            <div class="flex w-full items-center gap-3 rounded-lg px-2.5 py-2">
                <span
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300"
                >
                    <AlarmClockMinus class="h-4 w-4" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-lg font-bold tabular-nums leading-none text-foreground">{{ attention.late.toLocaleString() }}</span>
                    <span class="mt-0.5 block text-xs text-muted-foreground">Submitted late</span>
                </span>
                <Tooltip>
                    <TooltipTrigger as-child>
                        <button
                            type="button"
                            class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-muted-foreground outline-none transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                            aria-label="About late submissions"
                        >
                            <Info class="h-3.5 w-3.5" />
                        </button>
                    </TooltipTrigger>
                    <TooltipContent side="left" class="max-w-[15rem] text-xs leading-relaxed">
                        Handed in after their requirement's due date, in any status. The list has no late filter — look for the
                        <span class="font-semibold">Late</span> badge on each card.
                    </TooltipContent>
                </Tooltip>
            </div>
        </li>

        <li>
            <button
                type="button"
                :class="[rowClass, oldestDays === null ? 'cursor-default' : 'hover:bg-muted']"
                :disabled="oldestDays === null"
                :aria-label="
                    oldestDays === null
                        ? 'Nothing is waiting for review'
                        : `Oldest pending submission has waited ${oldestLabel} since it was submitted. Show pending submissions`
                "
                @click="emit('select-pending')"
            >
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg" :class="oldestTone">
                    <Hourglass class="h-4 w-4" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-lg font-bold tabular-nums leading-none text-foreground">{{ oldestLabel }}</span>
                    <span class="mt-0.5 block text-xs text-muted-foreground">
                        Oldest pending, waiting since submission
                        <span v-if="attention.oldest_pending_submitted_at" class="whitespace-nowrap">
                            ({{ formatDate(attention.oldest_pending_submitted_at) }})
                        </span>
                    </span>
                </span>
                <ChevronRight
                    v-if="oldestDays !== null"
                    class="h-4 w-4 shrink-0 text-muted-foreground/60 transition-transform group-hover:translate-x-0.5 motion-reduce:transition-none"
                />
            </button>
        </li>
    </ul>
</template>
