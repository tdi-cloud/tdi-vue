<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { type ResponseRegion } from '@/lib/publicForms';
import { Download } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

/**
 * Asks which regions to include before downloading a form's responses as a
 * CSV: all of them (the default), or one or more picked from the list.
 */
const props = defineProps<{
    formSlug: string;
    regions: ResponseRegion[];
}>();

const open = defineModel<boolean>('open', { required: true });

/** The regions picked; none picked means all regions. */
const picked = ref<string[]>([]);

const isAllRegions = computed(() => picked.value.length === 0);

// Every download starts from "All regions".
watch(open, (isOpen) => {
    if (isOpen) picked.value = [];
});

function chooseAllRegions(event: Event): void {
    picked.value = [];
    // Clicking it while it's already ticked keeps it ticked.
    (event.target as HTMLInputElement).checked = true;
}

function countOf(regions: ResponseRegion[]): number {
    return regions.reduce((total, region) => total + region.count, 0);
}

const totalCount = computed(() => countOf(props.regions));

const downloadCount = computed(() =>
    isAllRegions.value ? totalCount.value : countOf(props.regions.filter((region) => picked.value.includes(region.value))),
);

const downloadUrl = computed(() =>
    route('public-forms.admin.export', isAllRegions.value ? { slug: props.formSlug } : { slug: props.formSlug, regions: picked.value }),
);

function rowClass(isPicked: boolean): string {
    return [
        'flex cursor-pointer items-center gap-2.5 rounded-lg border px-3 py-2 text-xs transition-colors focus-within:ring-2 focus-within:ring-ring',
        isPicked ? 'border-blue-600 bg-blue-50 dark:border-blue-500 dark:bg-blue-950/30' : 'hover:bg-muted',
    ].join(' ');
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] max-w-lg overflow-y-auto !rounded-2xl">
            <DialogHeader>
                <DialogTitle>Download responses</DialogTitle>
                <DialogDescription class="text-xs">Download all regions, or pick one or more regions to include in the CSV.</DialogDescription>
            </DialogHeader>

            <fieldset class="grid min-w-0 gap-2">
                <legend class="sr-only">Regions to download</legend>

                <label :class="rowClass(isAllRegions)">
                    <input type="checkbox" class="h-4 w-4 shrink-0 accent-blue-600" :checked="isAllRegions" @change="chooseAllRegions" />
                    <span class="min-w-0 flex-1 font-semibold">All regions</span>
                    <span class="shrink-0 tabular-nums text-muted-foreground">{{ totalCount.toLocaleString() }}</span>
                </label>

                <div class="-mx-1 grid max-h-[50vh] gap-2 overflow-y-auto border-t px-1 py-2 pr-3 [scrollbar-width:thin] sm:grid-cols-2">
                    <label v-for="region in regions" :key="region.value" :class="rowClass(picked.includes(region.value))">
                        <input v-model="picked" type="checkbox" class="h-4 w-4 shrink-0 accent-blue-600" :value="region.value" />
                        <span class="min-w-0 flex-1 break-words">{{ region.label }}</span>
                        <span class="shrink-0 tabular-nums text-muted-foreground">{{ region.count.toLocaleString() }}</span>
                    </label>
                </div>
            </fieldset>

            <div class="flex justify-end gap-2 border-t pt-3">
                <Button type="button" variant="outline" size="sm" @click="open = false">Cancel</Button>
                <!-- A plain link, not an Inertia <Link>: the server answers with a file download -->
                <Button as-child size="sm" class="bg-blue-600 hover:bg-blue-700 dark:text-white">
                    <a :href="downloadUrl" @click="open = false">
                        <Download class="mr-1 h-3 w-3" /> Download {{ downloadCount.toLocaleString() }}
                        {{ downloadCount === 1 ? 'response' : 'responses' }}
                    </a>
                </Button>
            </div>
        </DialogContent>
    </Dialog>
</template>
