<script setup lang="ts">
import EmptyState from '@/components/EmptyState.vue';
import SearchEmptyState from '@/components/SearchEmptyState.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { type NonRespondentFilters, type NonRespondentsData } from '@/lib/publicForms';
import { Link, router } from '@inertiajs/vue3';
import { Building2, ChevronLeft, ChevronRight, Download, LoaderCircle, MapPin, Search, UserCheck, Users, UserX } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

/**
 * The "Not Yet Responded" tab: everyone in the employee list who has not
 * answered the form, with counts, a search, region and office filters and a
 * CSV of the same list. The filters are kept in the link; only this list is reloaded.
 */
const props = defineProps<{
    formSlug: string;
    /** Deferred: loads right after the page, so it is undefined at first. */
    data?: NonRespondentsData;
}>();

const updating = ref(false);

function load(changes: Partial<NonRespondentFilters>): void {
    const filters = { ...props.data?.filters, ...changes };

    router.get(
        route('public-forms.admin.show', props.formSlug),
        {
            tab: 'not-responded',
            nr_search: filters.search || undefined,
            nr_region: filters.region || undefined,
            nr_office: filters.office || undefined,
        },
        {
            only: ['nonRespondents'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => {
                updating.value = true;
            },
            onFinish: () => {
                updating.value = false;
            },
        },
    );
}

/* ── Search ───────────────────────────────────────────────────────────────── */

const search = ref('');
let debounce: ReturnType<typeof setTimeout>;

// The list is deferred, so the box is filled once it arrives.
watch(
    () => props.data,
    (data, previous) => {
        if (data && !previous) search.value = data.filters.search ?? '';
    },
    { immediate: true },
);

watch(search, (value) => {
    clearTimeout(debounce);
    if (value.trim() === (props.data?.filters.search ?? '')) return;
    debounce = setTimeout(() => load({ search: value.trim() || null }), 350);
});

/* ── Region and office ────────────────────────────────────────────────────── */

// Offices are listed per region, so a new region starts with every office.
function chooseRegion(region: string): void {
    load({ region: region || null, office: null });
}

function chooseOffice(office: string): void {
    load({ office: office || null });
}

const hasFilters = computed(() => Boolean(props.data?.filters.region || props.data?.filters.office));

function clearFilters(): void {
    search.value = '';
    load({ search: null, region: null, office: null });
}

/** "in Region VII · Cebu PO", or "in the employee list" without filters. */
const scopeLabel = computed(() => {
    const parts = [props.data?.filters.region, props.data?.filters.office].filter(Boolean);
    return parts.length ? `in ${parts.join(' · ')}` : 'in the employee list';
});

const responseRate = computed(() => {
    const totals = props.data?.totals;
    if (!totals?.employees) return 0;
    return Math.round((totals.responded / totals.employees) * 1000) / 10;
});

/* ── Download ─────────────────────────────────────────────────────────────── */

const downloadUrl = computed(() => {
    const filters = props.data?.filters;
    const query: Record<string, string> = { slug: props.formSlug };
    if (filters?.search) query.nr_search = filters.search;
    if (filters?.region) query.nr_region = filters.region;
    if (filters?.office) query.nr_office = filters.office;

    return route('public-forms.admin.non-respondents.export', query);
});

const selectClass =
    'h-8 w-full min-w-0 rounded-lg border bg-background pl-8 pr-2 text-xs text-foreground shadow-sm focus:outline-none focus:ring-2 focus:ring-ring disabled:opacity-60 sm:w-52';
</script>

<template>
    <!-- Loading -->
    <div v-if="!data" role="status" aria-live="polite" class="flex flex-col gap-4">
        <span class="sr-only">Loading the employees who have not responded…</span>
        <div aria-hidden="true" class="flex flex-col gap-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <div v-for="n in 3" :key="n" class="flex flex-col gap-2.5 rounded-2xl border bg-card p-4">
                    <Skeleton class="h-6 w-1/3" />
                    <Skeleton class="h-3 w-2/3" />
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Skeleton v-for="n in 3" :key="n" class="h-8 w-48 rounded-lg" />
            </div>
            <div class="flex flex-col divide-y rounded-2xl border">
                <div v-for="n in 6" :key="n" class="flex flex-col gap-2 px-5 py-3">
                    <Skeleton class="h-4 w-48" />
                    <Skeleton class="h-3 w-72" />
                </div>
            </div>
        </div>
    </div>

    <div v-else class="flex flex-col gap-4" :aria-busy="updating">
        <!-- Counts -->
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-900/60 dark:bg-amber-950/20">
                <p class="flex items-center gap-1.5 text-2xl font-extrabold tabular-nums leading-none text-amber-700 dark:text-amber-300">
                    <UserX class="h-5 w-5" aria-hidden="true" /> {{ data.totals.not_responded.toLocaleString() }}
                </p>
                <p class="mt-1.5 text-xs text-amber-800/80 dark:text-amber-200/80">Not yet responded {{ scopeLabel }}</p>
            </div>
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-900/60 dark:bg-emerald-950/20">
                <p class="flex items-center gap-1.5 text-2xl font-extrabold tabular-nums leading-none text-emerald-700 dark:text-emerald-300">
                    <UserCheck class="h-5 w-5" aria-hidden="true" /> {{ data.totals.responded.toLocaleString() }}
                </p>
                <p class="mt-1.5 text-xs text-emerald-800/80 dark:text-emerald-200/80">Responded {{ scopeLabel }}</p>
            </div>
            <div class="rounded-2xl border bg-background p-4">
                <p class="flex items-center gap-1.5 text-2xl font-extrabold tabular-nums leading-none">
                    <Users class="h-5 w-5 text-muted-foreground" aria-hidden="true" /> {{ responseRate }}%
                </p>
                <div
                    class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    :aria-valuenow="responseRate"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-label="Response rate"
                >
                    <div class="h-full rounded-full bg-emerald-500 transition-all" :style="{ width: `${responseRate}%` }" />
                </div>
                <p class="mt-1.5 text-xs text-muted-foreground">
                    Response rate, out of {{ data.totals.employees.toLocaleString() }} employee{{ data.totals.employees === 1 ? '' : 's' }}
                </p>
            </div>
        </div>

        <!-- Search, filters, download -->
        <div class="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative w-full sm:w-64">
                    <Search class="absolute left-2 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                    <Input v-model="search" class="h-8 pl-7 text-xs" placeholder="Search name or employee code…" aria-label="Search employees" />
                </div>

                <div class="relative w-full sm:w-auto">
                    <MapPin
                        class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <select
                        :value="data.filters.region ?? ''"
                        :class="selectClass"
                        aria-label="Region"
                        :disabled="!data.filter_options.regions.length"
                        @change="chooseRegion(($event.target as HTMLSelectElement).value)"
                    >
                        <option value="">All regions</option>
                        <option v-for="region in data.filter_options.regions" :key="region" :value="region">{{ region }}</option>
                    </select>
                </div>

                <div class="relative w-full sm:w-auto">
                    <Building2
                        class="pointer-events-none absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <select
                        :value="data.filters.office ?? ''"
                        :class="selectClass"
                        aria-label="Office or division"
                        :disabled="!data.filter_options.offices.length"
                        @change="chooseOffice(($event.target as HTMLSelectElement).value)"
                    >
                        <option value="">All offices and divisions</option>
                        <option v-for="office in data.filter_options.offices" :key="office" :value="office">{{ office }}</option>
                    </select>
                </div>

                <button
                    v-if="hasFilters || data.filters.search"
                    type="button"
                    class="text-xs font-semibold text-blue-700 hover:underline dark:text-blue-300"
                    @click="clearFilters"
                >
                    Clear all
                </button>

                <span v-if="updating" class="inline-flex items-center gap-1.5 text-xs text-muted-foreground" role="status">
                    <LoaderCircle class="h-3.5 w-3.5 animate-spin" aria-hidden="true" /> Updating…
                </span>
            </div>

            <!-- A plain link, not an Inertia <Link>: the server answers with a file download -->
            <Button v-if="data.employees.total" as-child size="sm" variant="outline" class="h-8 shrink-0 self-start text-xs lg:self-auto">
                <a :href="downloadUrl" :title="`Download the ${data.employees.total.toLocaleString()} employee(s) listed below`">
                    <Download class="mr-1 h-3 w-3" /> Download CSV
                </a>
            </Button>
        </div>

        <p class="-mt-1 text-[11px] text-muted-foreground">
            Based on the current employee list, matched by employee code. Someone who answered but is no longer in the list isn't counted.
        </p>

        <!-- Empty states -->
        <EmptyState
            v-if="!data.totals.employees"
            :icon="Users"
            class="rounded-2xl border border-dashed"
            title="No employees found"
            :description="hasFilters ? 'The employee list has no one in this region and office.' : 'The employee list is empty.'"
            :on-clear-filters="hasFilters ? clearFilters : undefined"
        />
        <EmptyState
            v-else-if="!data.totals.not_responded"
            :icon="UserCheck"
            class="rounded-2xl border border-dashed"
            title="Everyone has responded"
            :description="`All ${data.totals.employees.toLocaleString()} employee(s) ${scopeLabel} have answered this form.`"
        />
        <SearchEmptyState
            v-else-if="!data.employees.data.length && data.filters.search"
            class="rounded-2xl border border-dashed"
            :query="data.filters.search"
            description="No one who hasn't responded matches that name or employee code. They may have answered already."
            @clear-filters="search = ''"
            @search="search = $event"
        />

        <!-- The list -->
        <template v-else>
            <ul class="divide-y overflow-hidden rounded-2xl border bg-background" :class="{ 'opacity-60 transition-opacity': updating }">
                <li
                    v-for="employee in data.employees.data"
                    :key="employee.empcode"
                    class="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5"
                >
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <p class="text-sm font-bold">{{ employee.name }}</p>
                            <Badge variant="outline" class="text-[10px]">{{ employee.empcode }}</Badge>
                        </div>
                        <p class="mt-0.5 truncate text-xs text-muted-foreground">
                            {{ employee.position }}<template v-if="employee.office_division"> · {{ employee.office_division }}</template
                            ><template v-if="employee.region"> · {{ employee.region }}</template>
                        </p>
                    </div>
                    <p class="shrink-0 truncate text-xs" :class="employee.email ? 'text-muted-foreground' : 'italic text-muted-foreground/70'">
                        {{ employee.email ?? 'No account email' }}
                    </p>
                </li>
            </ul>

            <nav v-if="data.employees.last_page > 1" class="flex items-center justify-between text-sm" aria-label="Not yet responded pages">
                <p class="text-xs text-muted-foreground">Page {{ data.employees.current_page }} of {{ data.employees.last_page }}</p>
                <div class="flex items-center gap-1">
                    <template v-for="link in data.employees.links" :key="link.label">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            preserve-state
                            :only="['nonRespondents']"
                            class="inline-flex h-8 min-w-8 items-center justify-center rounded-lg border px-2 text-xs transition-colors"
                            :class="link.active ? 'border-blue-600 bg-blue-600 text-white' : 'text-muted-foreground hover:bg-muted'"
                            :aria-current="link.active ? 'page' : undefined"
                        >
                            <ChevronLeft v-if="link.label.includes('Previous')" class="h-3.5 w-3.5" aria-label="Previous page" />
                            <ChevronRight v-else-if="link.label.includes('Next')" class="h-3.5 w-3.5" aria-label="Next page" />
                            <span v-else v-html="link.label" />
                        </Link>
                        <span
                            v-else
                            class="inline-flex h-8 min-w-8 items-center justify-center rounded-lg px-2 text-xs text-muted-foreground opacity-40"
                            aria-hidden="true"
                        >
                            <ChevronLeft v-if="link.label.includes('Previous')" class="h-3.5 w-3.5" />
                            <ChevronRight v-else-if="link.label.includes('Next')" class="h-3.5 w-3.5" />
                            <span v-else v-html="link.label" />
                        </span>
                    </template>
                </div>
            </nav>
        </template>
    </div>
</template>
