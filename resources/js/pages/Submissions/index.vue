<script setup lang="ts">
import EditSubmittedAtDialog from '@/components/EditSubmittedAtDialog.vue';
import EmptyState from '@/components/EmptyState.vue';
import FilePreviewModal from '@/components/FilePreviewModal.vue';
import SearchEmptyState from '@/components/SearchEmptyState.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { useConfirm } from '@/composables/useConfirm';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useMediaQuery, usePreferredReducedMotion } from '@vueuse/core';
import { ChartPie, CheckCheck, FilterX, Inbox, LoaderCircle, Search, X } from 'lucide-vue-next';
import { computed, onMounted, ref, watch } from 'vue';
import AttendanceDialog from './components/AttendanceDialog.vue';
import ReviewSubmissionDialog from './components/ReviewSubmissionDialog.vue';
import SubmissionCard from './components/SubmissionCard.vue';
import SubmissionsDashboardPanel from './components/SubmissionsDashboardPanel.vue';
import {
    docTitle,
    fileUrl,
    participantName,
    STATUSES,
    type PaginatedSubmissions,
    type ProgramRef,
    type Submission,
    type SubmissionsDashboard,
    type SubmissionStats,
    type SubmissionStatus,
} from './submissions';

const props = defineProps<{
    submissions: PaginatedSubmissions;
    programs: ProgramRef[];
    // One per requirement title (e.g. "REAP — Terminal Report and Re-entry Action Plan"), then "Other documents".
    requirements: { value: string; label: string }[];
    // Distinct employee regions (REGION column) for the region filter.
    regions: string[];
    // Deferred: whole-table counts, shown as "of N overall" on the status tiles while other filters narrow the overview.
    stats?: SubmissionStats;
    // Deferred: the overview panel; follows every filter except status.
    dashboard?: SubmissionsDashboard;
    filters: {
        status?: string;
        program_code?: string;
        requirement?: string;
        region?: string;
        search?: string;
    };
    // Superadmin only — "Approve all" here spans every program.
    canApproveAll: boolean;
    // Pending submissions matching the current program/region/search filters.
    approvablePendingCount: number;
    // "Did you mean …?" when a search finds nothing (server-side SearchSuggester).
    suggestion?: string | null;
}>();

/* ===================== FILTERS ===================== */

const search = ref(props.filters.search ?? '');
const filterProgram = ref(props.filters.program_code || 'all');
const filterRequirement = ref(props.filters.requirement || 'all');
const filterRegion = ref(props.filters.region || 'all');
const filterStatus = ref(props.filters.status || 'all');

const clearFilters = () => {
    search.value = '';
    filterProgram.value = 'all';
    filterRequirement.value = 'all';
    filterRegion.value = 'all';
    filterStatus.value = 'all';
};

const applyFilters = () => {
    router.get(
        route('submissions.index'),
        {
            search: search.value || undefined,
            program_code: filterProgram.value === 'all' ? undefined : filterProgram.value,
            requirement: filterRequirement.value === 'all' ? undefined : filterRequirement.value,
            region: filterRegion.value === 'all' ? undefined : filterRegion.value,
            status: filterStatus.value === 'all' ? undefined : filterStatus.value,
        },
        { preserveScroll: true, preserveState: true, replace: true },
    );
};

let debounce: ReturnType<typeof setTimeout>;
watch([search, filterProgram, filterRequirement, filterRegion, filterStatus], () => {
    clearTimeout(debounce);
    debounce = setTimeout(applyFilters, 350);
});

const programTitle = (code: string) => props.programs.find((p) => p.program_code === code)?.title ?? code;
const requirementLabel = (value: string) => props.requirements.find((r) => r.value === value)?.label ?? value;

/** One removable chip per active filter (follows the inputs right away, before the list reloads). */
const activeChips = computed(() => {
    const chips: { key: string; label: string; value: string; clear: () => void }[] = [];
    if (search.value) chips.push({ key: 'search', label: 'Search', value: `“${search.value}”`, clear: () => (search.value = '') });
    if (filterProgram.value !== 'all')
        chips.push({ key: 'program', label: 'Program', value: programTitle(filterProgram.value), clear: () => (filterProgram.value = 'all') });
    if (filterRequirement.value !== 'all')
        chips.push({
            key: 'requirement',
            label: 'Requirement',
            value: requirementLabel(filterRequirement.value),
            clear: () => (filterRequirement.value = 'all'),
        });
    if (filterRegion.value !== 'all')
        chips.push({ key: 'region', label: 'Region', value: filterRegion.value, clear: () => (filterRegion.value = 'all') });
    if (filterStatus.value !== 'all')
        chips.push({ key: 'status', label: 'Status', value: filterStatus.value, clear: () => (filterStatus.value = 'all') });
    return chips;
});

/* ===================== OVERVIEW PANEL ===================== */

// Desktop shows the overview beside the list; smaller screens open it in a sheet.
const isDesktop = useMediaQuery('(min-width: 1280px)');
const showOverview = ref(false);
watch(isDesktop, (desktop) => {
    if (desktop) showOverview.value = false;
});

// The deferred prop is missing again on every filter change until it reloads: keep the last figures
// on screen (dimmed) instead of flashing the skeleton.
const dashboardData = ref<SubmissionsDashboard | null>(props.dashboard ?? null);
watch(
    () => props.dashboard,
    (fresh) => {
        if (fresh) dashboardData.value = fresh;
    },
);
const dashboardRefreshing = computed(() => !props.dashboard && dashboardData.value !== null);

// The figures follow the applied program, requirement, region and search filters (never status).
const dashboardScoped = computed(() => !!(props.filters.search || props.filters.program_code || props.filters.requirement || props.filters.region));

const resetDashboardScope = () => {
    search.value = '';
    filterProgram.value = 'all';
    filterRequirement.value = 'all';
    filterRegion.value = 'all';
};

// Clicking the active figure again clears that filter. On phones the sheet closes so the list shows.
const selectStatus = (status: 'all' | SubmissionStatus) => {
    filterStatus.value = status === 'all' || filterStatus.value === status ? 'all' : status;
    showOverview.value = false;
};
const selectProgram = (programCode: string) => {
    filterProgram.value = filterProgram.value === programCode ? 'all' : programCode;
    showOverview.value = false;
};
const selectRegion = (region: string) => {
    filterRegion.value = filterRegion.value === region ? 'all' : region;
    showOverview.value = false;
};

/* ===================== FILE PREVIEW ===================== */

const showFilePreview = ref(false);
const previewSubmission = ref<Submission | null>(null);

const openFilePreview = (s: Submission) => {
    previewSubmission.value = s;
    showFilePreview.value = true;
};

/* ===================== EDIT SUBMISSION DATE ===================== */

// Admins can correct the submission date (e.g. to clear a wrong "Late" indication).
const showEditDate = ref(false);
const editDateTarget = ref<Submission | null>(null);

const openEditDate = (s: Submission) => {
    editDateTarget.value = s;
    showEditDate.value = true;
};

/* ===================== REVIEW DIALOG ===================== */

const showReview = ref(false);
const reviewTarget = ref<Submission | null>(null);

const openReview = (s: Submission) => {
    reviewTarget.value = s;
    showReview.value = true;
};

/* ===================== ATTENDANCE DIALOG ===================== */

const showAttendance = ref(false);
const attendanceTarget = ref<Submission | null>(null);

const openAttendance = (s: Submission) => {
    attendanceTarget.value = s;
    showAttendance.value = true;
};

/* ===================== REMOVE SUBMISSION ===================== */

const { confirmDialog } = useConfirm();
const removingId = ref<number | null>(null);

// For wrongly uploaded submissions — deletes the record and its uploaded file.
const removeSubmission = async (s: Submission) => {
    const confirmed = await confirmDialog(
        `Remove the "${docTitle(s)}" submission of ${participantName(s)}? The uploaded file will also be deleted.`,
        { title: 'Remove submission?', confirmText: 'Remove' },
    );
    if (!confirmed) return;

    removingId.value = s.id;
    router.delete(route('submissions.destroy', s.id), {
        preserveScroll: true,
        onFinish: () => {
            removingId.value = null;
        },
    });
};

/* ===================== APPROVE ALL (superadmin) ===================== */

const approvingAll = ref(false);

const approveAll = async () => {
    const count = props.approvablePendingCount;
    if (!count) return;
    const selectedProgramTitle = props.programs.find((p) => p.program_code === filterProgram.value)?.title;
    const scope = selectedProgramTitle ? `of "${selectedProgramTitle}"` : 'across all programs';
    const regionScope = filterRegion.value === 'all' ? '' : ` in ${filterRegion.value}`;
    const selectedRequirementLabel = props.requirements.find((r) => r.value === filterRequirement.value)?.label;
    const requirementScope = selectedRequirementLabel ? ` for "${selectedRequirementLabel}"` : '';
    const confirmed = await confirmDialog(
        `Approve all ${count} pending submission(s)${requirementScope} ${scope}${regionScope}${search.value ? ' that match your search' : ''}? Rejected submissions will not be changed.`,
        { title: 'Approve all pending submissions?', confirmText: 'Approve all' },
    );
    if (!confirmed) return;

    approvingAll.value = true;
    router.post(
        route('submissions.approve-all'),
        {
            program_code: filterProgram.value === 'all' ? null : filterProgram.value,
            requirement: filterRequirement.value === 'all' ? null : filterRequirement.value,
            region: filterRegion.value === 'all' ? null : filterRegion.value,
            search: search.value || null,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                approvingAll.value = false;
            },
        },
    );
};

/* ===================== PAGINATION ===================== */

// Page links keep the scroll position (and the overview), then bring the top of the list into view.
const listTop = ref<HTMLElement | null>(null);
const reducedMotion = usePreferredReducedMotion();
const scrollToList = () => {
    const top = listTop.value?.getBoundingClientRect().top ?? 0;
    if (top < 0) listTop.value?.scrollIntoView({ behavior: reducedMotion.value === 'reduce' ? 'auto' : 'smooth', block: 'start' });
};

// Kapag galing sa notification (may ?submission_id=), i-open agad ang review
// dialog para doon mismong submission na kaka-encode lang.
onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const submissionId = params.get('submission_id');
    if (!submissionId) return;

    const target = props.submissions.data.find((s) => String(s.id) === submissionId);
    if (target) openReview(target);
});
</script>

<template>
    <Head title="Submissions" />

    <AppLayout>
        <div class="tdi-dashboard flex h-full flex-1 flex-col p-4 sm:p-6">
            <div class="flex flex-1 items-start gap-6">
                <!-- ===================== WORKSPACE ===================== -->
                <div class="flex min-w-0 flex-1 flex-col gap-5">
                    <!-- Header -->
                    <section class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex min-w-0 items-center gap-3.5">
                            <div
                                class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-blue-600 to-blue-800 shadow-md shadow-blue-700/20 ring-1 ring-inset ring-white/10"
                            >
                                <Inbox class="h-5 w-5 text-white" />
                            </div>
                            <div class="min-w-0">
                                <h1 class="text-xl font-bold leading-tight tracking-tight text-foreground sm:text-2xl">Submissions</h1>
                                <p class="mt-0.5 text-sm text-muted-foreground">
                                    All requirement submissions across every program — review and set status here.
                                </p>
                            </div>
                        </div>

                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            <!-- Overview sheet trigger (below xl, where the panel isn't beside the list) -->
                            <Button
                                v-if="!isDesktop"
                                variant="outline"
                                class="h-10 flex-1 gap-1.5 text-sm font-semibold sm:flex-none"
                                aria-haspopup="dialog"
                                :aria-expanded="showOverview"
                                @click="showOverview = true"
                            >
                                <ChartPie class="h-4 w-4 text-blue-600 dark:text-blue-400" />
                                Overview
                                <span
                                    v-if="dashboardData?.totals.pending"
                                    class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-amber-100 px-1.5 text-[11px] font-bold tabular-nums leading-none text-amber-800 dark:bg-amber-500/15 dark:text-amber-300"
                                    :aria-label="`${dashboardData.totals.pending} pending`"
                                >
                                    {{ dashboardData.totals.pending > 999 ? '999+' : dashboardData.totals.pending }}
                                </span>
                            </Button>

                            <!-- Approve all pending (superadmin only; follows the program, requirement, region and search filters) -->
                            <Button
                                v-if="canApproveAll"
                                class="h-10 flex-1 bg-emerald-600 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-emerald-700 focus-visible:ring-emerald-500 dark:bg-emerald-600 dark:hover:bg-emerald-500 sm:flex-none"
                                :disabled="!approvablePendingCount || approvingAll"
                                @click="approveAll"
                            >
                                <LoaderCircle v-if="approvingAll" class="h-4 w-4 animate-spin" />
                                <CheckCheck v-else class="h-4 w-4" />
                                Approve all
                                <span
                                    v-if="approvablePendingCount"
                                    class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-white/25 px-1.5 text-[11px] font-bold leading-none"
                                >
                                    {{ approvablePendingCount > 999 ? '999+' : approvablePendingCount }}
                                </span>
                            </Button>
                        </div>
                    </section>

                    <!-- Filters -->
                    <section class="flex flex-col gap-3" aria-label="Filter submissions">
                        <div
                            class="grid grid-cols-1 gap-2.5 rounded-xl border border-border bg-card p-3 shadow-[var(--tdi-shadow)] sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-2 2xl:grid-cols-4"
                        >
                            <!-- Search -->
                            <div class="relative sm:col-span-2 lg:col-span-4 xl:col-span-2 2xl:col-span-4">
                                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    v-model="search"
                                    class="h-10 w-full bg-background pl-9 text-sm"
                                    placeholder="Search name, empcode, or requirement..."
                                    aria-label="Search submissions"
                                />
                            </div>

                            <!-- Program filter -->
                            <Select v-model="filterProgram">
                                <SelectTrigger class="h-10 w-full min-w-0 bg-background text-sm" aria-label="Filter by program">
                                    <SelectValue placeholder="All programs" class="truncate" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem class="text-xs" value="all">All programs</SelectItem>
                                    <SelectItem v-for="p in programs" :key="p.id" :value="p.program_code" class="text-xs">
                                        {{ p.title }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>

                            <!-- Requirement filter (by title, across every program and batch) -->
                            <Select v-model="filterRequirement">
                                <SelectTrigger class="h-10 w-full min-w-0 bg-background text-sm" aria-label="Filter by requirement">
                                    <SelectValue placeholder="All requirements" class="truncate" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem class="text-xs" value="all">All requirements</SelectItem>
                                    <SelectItem v-for="r in requirements" :key="r.value" :value="r.value" class="text-xs">
                                        {{ r.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>

                            <!-- Region filter -->
                            <Select v-model="filterRegion">
                                <SelectTrigger class="h-10 w-full bg-background text-sm" aria-label="Filter by region">
                                    <SelectValue placeholder="All regions" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem class="text-xs" value="all">All regions</SelectItem>
                                    <SelectItem v-for="r in regions" :key="r" :value="r" class="text-xs">{{ r }}</SelectItem>
                                </SelectContent>
                            </Select>

                            <!-- Status filter -->
                            <Select v-model="filterStatus">
                                <SelectTrigger class="h-10 w-full bg-background text-sm" aria-label="Filter by status">
                                    <SelectValue placeholder="All status" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem class="text-xs" value="all">All status</SelectItem>
                                    <SelectItem v-for="st in STATUSES" :key="st" :value="st" class="text-xs">{{ st }}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <!-- Active filter chips + result count -->
                        <div ref="listTop" class="flex scroll-mt-4 flex-wrap items-center gap-1.5">
                            <p class="mr-1 text-xs text-muted-foreground" aria-live="polite">
                                <span class="font-semibold tabular-nums text-foreground">{{ submissions.total.toLocaleString() }}</span>
                                {{ submissions.total === 1 ? 'submission' : 'submissions' }}
                                <template v-if="submissions.total"> · showing {{ submissions.from ?? 0 }}–{{ submissions.to ?? 0 }}</template>
                            </p>
                            <TransitionGroup
                                tag="ul"
                                class="contents"
                                aria-label="Active filters"
                                enter-active-class="transition duration-150 ease-out motion-reduce:transition-none"
                                enter-from-class="opacity-0 scale-95"
                                leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
                                leave-to-class="opacity-0 scale-95"
                            >
                                <li
                                    v-for="chip in activeChips"
                                    :key="chip.key"
                                    class="inline-flex max-w-full items-center gap-1 rounded-full border border-blue-200 bg-blue-50 py-0.5 pl-2.5 pr-0.5 text-xs text-blue-900 dark:border-blue-400/25 dark:bg-blue-500/10 dark:text-blue-100"
                                >
                                    <span class="text-blue-700/80 dark:text-blue-300/80">{{ chip.label }}:</span>
                                    <span class="max-w-[14rem] truncate font-medium" :title="chip.value">{{ chip.value }}</span>
                                    <button
                                        type="button"
                                        class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-blue-700 outline-none transition-colors hover:bg-blue-200/70 focus-visible:ring-2 focus-visible:ring-ring dark:text-blue-300 dark:hover:bg-blue-400/20"
                                        :aria-label="`Remove ${chip.label.toLowerCase()} filter`"
                                        @click="chip.clear()"
                                    >
                                        <X class="h-3 w-3" />
                                    </button>
                                </li>
                            </TransitionGroup>
                            <button
                                v-if="activeChips.length > 1"
                                type="button"
                                class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-xs font-medium text-muted-foreground outline-none transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                                @click="clearFilters"
                            >
                                <FilterX class="h-3.5 w-3.5" /> Clear all
                            </button>
                        </div>
                    </section>

                    <!-- Empty -->
                    <template v-if="!submissions.data.length">
                        <SearchEmptyState
                            v-if="filters.search"
                            :query="filters.search"
                            :suggestion="suggestion"
                            @search="search = $event"
                            @clear-filters="clearFilters"
                        />
                        <EmptyState
                            v-else-if="filterProgram !== 'all' || filterRequirement !== 'all' || filterRegion !== 'all' || filterStatus !== 'all'"
                            variant="filtered"
                            title="No submissions found"
                            description="Try a different program, requirement, region or status filter."
                            @clear-filters="clearFilters"
                        />
                        <EmptyState
                            v-else
                            :icon="Inbox"
                            title="No submissions yet"
                            description="Requirement submissions from participants of every program will appear here."
                        />
                    </template>

                    <!-- List -->
                    <section v-else class="flex flex-col gap-3" aria-label="Submissions">
                        <SubmissionCard
                            v-for="s in submissions.data"
                            :key="s.id"
                            :submission="s"
                            :removing="removingId === s.id"
                            @review="openReview"
                            @preview="openFilePreview"
                            @attendance="openAttendance"
                            @edit-date="openEditDate"
                            @remove="removeSubmission"
                        />

                        <!-- Pagination -->
                        <nav
                            v-if="submissions.last_page > 1"
                            class="mt-1 flex flex-col items-center gap-3 sm:flex-row sm:justify-between"
                            aria-label="Submissions pagination"
                        >
                            <p class="text-xs text-muted-foreground">
                                Page <span class="font-semibold text-foreground">{{ submissions.current_page }}</span> of
                                <span class="font-semibold text-foreground">{{ submissions.last_page }}</span>
                            </p>
                            <div class="flex max-w-full flex-wrap items-center justify-center gap-1">
                                <template v-for="link in submissions.links" :key="link.label">
                                    <Link
                                        v-if="link.url"
                                        :href="link.url"
                                        preserve-scroll
                                        preserve-state
                                        class="inline-flex h-9 min-w-9 items-center justify-center rounded-lg border px-2.5 text-xs font-medium tabular-nums outline-none transition-colors focus-visible:ring-2 focus-visible:ring-ring"
                                        :class="
                                            link.active
                                                ? 'border-blue-600 bg-blue-600 text-white shadow-sm dark:border-blue-500 dark:bg-blue-600'
                                                : 'border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                                        "
                                        :aria-current="link.active ? 'page' : undefined"
                                        @success="scrollToList"
                                    >
                                        <span v-html="link.label" />
                                    </Link>
                                    <span
                                        v-else
                                        class="inline-flex h-9 min-w-9 items-center justify-center rounded-lg px-2.5 text-xs text-muted-foreground opacity-40"
                                        v-html="link.label"
                                    />
                                </template>
                            </div>
                        </nav>
                    </section>
                </div>

                <!-- ===================== OVERVIEW (xl and up) ===================== -->
                <aside
                    v-if="isDesktop"
                    class="sticky top-4 flex max-h-[calc(100svh-2rem)] w-[340px] shrink-0 flex-col gap-3 self-start overflow-y-auto overscroll-contain pb-1 pr-1 [scrollbar-gutter:stable] [scrollbar-width:thin]"
                    aria-labelledby="submissions-overview-title"
                >
                    <h2 id="submissions-overview-title" class="flex items-center gap-2 px-0.5 text-sm font-semibold text-foreground">
                        <ChartPie class="h-4 w-4 text-blue-600 dark:text-blue-400" /> Overview
                    </h2>
                    <SubmissionsDashboardPanel
                        :dashboard="dashboardData"
                        :refreshing="dashboardRefreshing"
                        :stats="stats"
                        :active-status="filterStatus"
                        :active-program="filterProgram"
                        :active-region="filterRegion"
                        :scoped="dashboardScoped"
                        @select-status="selectStatus"
                        @select-program="selectProgram"
                        @select-region="selectRegion"
                        @reset-scope="resetDashboardScope"
                    />
                </aside>
            </div>
        </div>

        <!-- Overview sheet (below xl) -->
        <Sheet v-if="!isDesktop" v-model:open="showOverview">
            <SheetContent
                side="right"
                class="tdi-dashboard flex w-full flex-col gap-0 bg-none p-0 data-[state=closed]:duration-150 data-[state=open]:duration-200 sm:max-w-md"
            >
                <SheetHeader class="shrink-0 border-b border-border px-5 py-4 pr-12 text-left">
                    <SheetTitle class="flex items-center gap-2 text-base">
                        <ChartPie class="h-4 w-4 text-blue-600 dark:text-blue-400" /> Submission overview
                    </SheetTitle>
                    <SheetDescription class="text-xs">Tap a figure to filter the list.</SheetDescription>
                </SheetHeader>
                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain p-4">
                    <SubmissionsDashboardPanel
                        :dashboard="dashboardData"
                        :refreshing="dashboardRefreshing"
                        :stats="stats"
                        :active-status="filterStatus"
                        :active-program="filterProgram"
                        :active-region="filterRegion"
                        :scoped="dashboardScoped"
                        @select-status="selectStatus"
                        @select-program="selectProgram"
                        @select-region="selectRegion"
                        @reset-scope="resetDashboardScope"
                    />
                </div>
            </SheetContent>
        </Sheet>

        <ReviewSubmissionDialog v-model:open="showReview" :submission="reviewTarget" @preview="openFilePreview" />

        <AttendanceDialog v-model:open="showAttendance" :submission="attendanceTarget" />

        <EditSubmittedAtDialog
            v-model:open="showEditDate"
            :submission="editDateTarget"
            :participant-name="editDateTarget ? participantName(editDateTarget) : undefined"
        />

        <!-- File preview modal -->
        <FilePreviewModal
            :open="showFilePreview"
            :file-url="previewSubmission ? fileUrl(previewSubmission) : null"
            :title="previewSubmission ? participantName(previewSubmission) : undefined"
            :description="previewSubmission ? docTitle(previewSubmission) : undefined"
            @update:open="showFilePreview = $event"
        />
    </AppLayout>
</template>
