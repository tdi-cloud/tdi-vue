<script setup lang="ts">
import type { DashboardCountRow, FormDashboardData } from '@/lib/publicForms';
import { computed } from 'vue';
import { CATEGORICAL_COLOR_COUNT, formatPercent } from './charts';
import DashboardBarList from './DashboardBarList.vue';
import DashboardCard from './DashboardCard.vue';
import DashboardDonutChart from './DashboardDonutChart.vue';
import DashboardTable from './DashboardTable.vue';

/** Who responded: by region, office/division, sex, plantilla status and salary grade. */
const props = defineProps<{ profile: FormDashboardData['profile'] }>();

const COLUMNS = [
    { key: 'label', label: 'Group' },
    { key: 'count', label: 'People', numeric: true },
    { key: 'percent', label: 'Share of responses', numeric: true },
];

function tableRows(rows: DashboardCountRow[]) {
    return rows.map((row) => ({ label: row.label, count: row.count.toLocaleString(), percent: formatPercent(row.percent) }));
}

const regionNote = computed(() => {
    const top = props.profile.regions[0];
    return top && top.label !== 'Not stated' ? `Most responses came from ${top.label} (${formatPercent(top.percent)}).` : undefined;
});

const officeNote = computed(() => {
    const top = props.profile.offices[0];
    return top && top.label !== 'Not stated' ? `${top.label} sent the most (${formatPercent(top.percent)}).` : undefined;
});

/** A donut while every status can have a color of its own; with more, bars keep each one apart. */
const plantillaAsDonut = computed(() => props.profile.plantilla_status.length <= CATEGORICAL_COLOR_COUNT);
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <DashboardCard title="By region" :subtitle="regionNote" print-chart class="md:row-span-2">
            <template #chart>
                <DashboardBarList :rows="profile.regions" percent-of="of all responses" label="Responses by region" />
            </template>
            <template #table>
                <DashboardTable caption="Responses by region" :columns="COLUMNS" :rows="tableRows(profile.regions)" />
            </template>
        </DashboardCard>

        <DashboardCard title="By office or division" :subtitle="officeNote ?? 'No response has an office or division.'" print-chart>
            <template #chart>
                <DashboardBarList :rows="profile.offices" percent-of="of all responses" label="Responses by office or division" cap-height />
            </template>
            <template #table>
                <DashboardTable caption="Responses by office or division" :columns="COLUMNS" :rows="tableRows(profile.offices)" cap-height />
            </template>
        </DashboardCard>

        <DashboardCard title="By salary grade" subtitle="Grouped in salary grade bands." print-chart>
            <template #chart>
                <DashboardBarList :rows="profile.salary_grade" percent-of="of all responses" label="Responses by salary grade" />
            </template>
            <template #table>
                <DashboardTable caption="Responses by salary grade" :columns="COLUMNS" :rows="tableRows(profile.salary_grade)" />
            </template>
        </DashboardCard>

        <DashboardCard title="By sex">
            <template #chart>
                <DashboardDonutChart :rows="profile.sex" center-label="Respondents" label="Responses by sex" />
            </template>
            <template #table>
                <DashboardTable caption="Responses by sex" :columns="COLUMNS" :rows="tableRows(profile.sex)" />
            </template>
        </DashboardCard>

        <DashboardCard title="By plantilla status" :print-chart="!plantillaAsDonut">
            <template #chart>
                <DashboardDonutChart
                    v-if="plantillaAsDonut"
                    :rows="profile.plantilla_status"
                    center-label="Respondents"
                    label="Responses by plantilla status"
                />
                <DashboardBarList v-else :rows="profile.plantilla_status" percent-of="of all responses" label="Responses by plantilla status" />
            </template>
            <template #table>
                <DashboardTable caption="Responses by plantilla status" :columns="COLUMNS" :rows="tableRows(profile.plantilla_status)" />
            </template>
        </DashboardCard>
    </div>
</template>
