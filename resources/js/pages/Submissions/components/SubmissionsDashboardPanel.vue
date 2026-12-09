<script setup lang="ts">
import { Skeleton } from '@/components/ui/skeleton';
import { TooltipProvider } from '@/components/ui/tooltip';
import { Building2, History, LoaderCircle, MapPin, PieChart, RotateCcw, TriangleAlert } from 'lucide-vue-next';
import { computed } from 'vue';
import type { SubmissionStats, SubmissionStatus, SubmissionsDashboard } from '../submissions';
import BreakdownBars from './BreakdownBars.vue';
import NeedsAttention from './NeedsAttention.vue';
import RecentlyReviewed from './RecentlyReviewed.vue';
import SubmissionStatusOverview from './SubmissionStatusOverview.vue';

/**
 * The Submissions overview: status split, what needs attention, pending by
 * program and region, and recent reviews. Every figure follows the list's
 * program, requirement, region and search filters, never its status filter;
 * clicking one sets the list's own filter.
 */
const props = defineProps<{
    /** Null until the deferred prop first arrives. */
    dashboard: SubmissionsDashboard | null;
    /** The filters changed and fresh figures are on their way (the old ones stay, dimmed). */
    refreshing: boolean;
    stats?: SubmissionStats;
    activeStatus: string;
    activeProgram: string;
    activeRegion: string;
    /** Whether program, requirement, region or search narrow the figures. */
    scoped: boolean;
}>();

const emit = defineEmits<{
    (e: 'select-status', status: 'all' | SubmissionStatus): void;
    (e: 'select-program', programCode: string): void;
    (e: 'select-region', region: string): void;
    (e: 'reset-scope'): void;
}>();

const programRows = computed(() => (props.dashboard?.programs ?? []).map((p) => ({ value: p.program_code, label: p.title, pending: p.pending })));
const regionRows = computed(() =>
    (props.dashboard?.regions ?? []).map((r) => ({ value: r.name, label: r.name, pending: r.pending, total: r.total })),
);

const surface = 'rounded-xl border border-border bg-card p-4 shadow-[var(--tdi-shadow)]';
const heading = 'flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-muted-foreground';
</script>

<template>
    <TooltipProvider :delay-duration="200">
        <div class="flex flex-col gap-3" :aria-busy="refreshing || !dashboard">
            <!-- Scope -->
            <div class="flex items-center justify-between gap-2 px-0.5">
                <p class="flex min-w-0 items-center gap-1.5 text-xs text-muted-foreground">
                    <LoaderCircle v-if="refreshing" class="h-3.5 w-3.5 shrink-0 animate-spin text-blue-600 dark:text-blue-400" aria-hidden="true" />
                    <span
                        v-else
                        class="h-1.5 w-1.5 shrink-0 rounded-full"
                        :class="scoped ? 'bg-blue-600 dark:bg-blue-400' : 'bg-emerald-500'"
                        aria-hidden="true"
                    />
                    <span class="truncate" aria-live="polite">{{
                        refreshing ? 'Updating…' : scoped ? 'Based on current filters' : 'All programs and regions'
                    }}</span>
                </p>
                <button
                    v-if="scoped"
                    type="button"
                    class="inline-flex shrink-0 items-center gap-1 rounded-md px-2 py-1 text-[11px] font-medium text-blue-700 outline-none transition-colors hover:bg-blue-50 focus-visible:ring-2 focus-visible:ring-ring dark:text-blue-300 dark:hover:bg-blue-500/10"
                    title="Clear search, program, requirement and region"
                    @click="emit('reset-scope')"
                >
                    <RotateCcw class="h-3 w-3" /> Reset
                </button>
            </div>

            <!-- First load -->
            <div v-if="!dashboard" role="status" class="flex flex-col gap-3">
                <span class="sr-only">Loading the submission overview…</span>
                <div v-for="n in 4" :key="n" :class="surface" aria-hidden="true">
                    <Skeleton class="h-3 w-1/3" />
                    <div v-if="n === 1" class="mt-4 flex items-center gap-4">
                        <Skeleton class="h-[7.5rem] w-[7.5rem] rounded-full" />
                        <div class="flex flex-1 flex-col gap-2">
                            <Skeleton class="h-3 w-2/3" />
                            <Skeleton class="h-8 w-1/2" />
                        </div>
                    </div>
                    <div class="mt-4 flex flex-col gap-2.5">
                        <Skeleton class="h-8 w-full" />
                        <Skeleton class="h-8 w-5/6" />
                    </div>
                </div>
            </div>

            <div
                v-else
                class="flex flex-col gap-3 transition-opacity duration-200 motion-reduce:transition-none"
                :class="refreshing ? 'opacity-60' : ''"
            >
                <!-- 1–2. Status overview + quick filters -->
                <section :class="surface" aria-labelledby="sd-status">
                    <h2 id="sd-status" :class="heading" class="mb-3.5"><PieChart class="h-3.5 w-3.5" /> Status overview</h2>
                    <SubmissionStatusOverview
                        :totals="dashboard.totals"
                        :overall="stats"
                        :active-status="activeStatus"
                        :scoped="scoped"
                        @select-status="emit('select-status', $event)"
                    />
                </section>

                <!-- 3. Needs attention -->
                <section
                    class="rounded-xl border border-amber-300/70 bg-gradient-to-b from-amber-50/80 to-card p-3 shadow-[var(--tdi-shadow)] dark:border-amber-400/25 dark:from-amber-500/[0.07]"
                    aria-labelledby="sd-attention"
                >
                    <h2 id="sd-attention" :class="heading" class="mb-2 px-1 text-amber-800 dark:text-amber-300">
                        <TriangleAlert class="h-3.5 w-3.5" /> Needs attention
                    </h2>
                    <NeedsAttention
                        :attention="dashboard.attention"
                        :active-status="activeStatus"
                        @select-pending="emit('select-status', 'Pending')"
                    />
                </section>

                <!-- 4. Pending by program -->
                <section :class="surface" aria-labelledby="sd-programs">
                    <h2 id="sd-programs" :class="heading" class="mb-2.5"><Building2 class="h-3.5 w-3.5" /> Most pending by program</h2>
                    <BreakdownBars
                        :rows="programRows"
                        :active-value="activeProgram"
                        label="Programs with the most pending submissions"
                        empty-text="No pending submissions — every program is caught up."
                        @select="emit('select-program', $event)"
                    />
                </section>

                <!-- 5. By region -->
                <section :class="surface" aria-labelledby="sd-regions">
                    <h2 id="sd-regions" :class="heading" class="mb-2.5"><MapPin class="h-3.5 w-3.5" /> By region</h2>
                    <BreakdownBars
                        :rows="regionRows"
                        :active-value="activeRegion"
                        :max-visible="6"
                        label="Pending and total submissions per region"
                        empty-text="No submissions with a region in this view."
                        @select="emit('select-region', $event)"
                    />
                </section>

                <!-- 6. Recently reviewed -->
                <section :class="surface" aria-labelledby="sd-recent">
                    <h2 id="sd-recent" :class="heading" class="mb-2.5"><History class="h-3.5 w-3.5" /> Recently reviewed</h2>
                    <RecentlyReviewed :items="dashboard.recently_reviewed" />
                </section>
            </div>
        </div>
    </TooltipProvider>
</template>
