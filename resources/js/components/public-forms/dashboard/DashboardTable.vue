<script setup lang="ts">
/** The table view of a dashboard chart (screen readers, lite mode and print). */
defineProps<{
    caption: string;
    columns: { key: string; label: string; numeric?: boolean }[];
    rows: Record<string, string | number | null>[];
    /** For long lists: at most about 28rem tall, scrolling inside with the header in view. Prints in full. */
    capHeight?: boolean;
    /** For tables with several columns: less padding, and headings may take two lines. */
    compact?: boolean;
}>();
</script>

<template>
    <div
        class="overflow-x-auto rounded-xl border bg-background"
        :class="{
            'max-h-[28rem] overflow-y-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring print:max-h-none print:overflow-visible':
                capHeight,
        }"
        :tabindex="capHeight ? 0 : undefined"
        :role="capHeight ? 'region' : undefined"
        :aria-label="capHeight ? caption : undefined"
    >
        <table class="w-full border-collapse text-left text-xs">
            <caption class="sr-only">
                {{
                    caption
                }}
            </caption>
            <!-- The tint is on the row over an opaque head, so a sticky header hides the rows scrolling under it. -->
            <thead
                class="bg-background text-[11px] uppercase tracking-wide text-muted-foreground"
                :class="{ 'sticky top-0 z-10 print:static': capHeight }"
            >
                <tr class="bg-muted/70">
                    <th
                        v-for="column in columns"
                        :key="column.key"
                        scope="col"
                        class="py-2 font-semibold"
                        :class="[
                            compact ? 'px-2' : 'px-3',
                            column.numeric ? 'text-right' : '',
                            column.numeric && !compact ? 'whitespace-nowrap' : '',
                        ]"
                    >
                        {{ column.label }}
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y">
                <tr v-for="(row, index) in rows" :key="index" class="break-inside-avoid">
                    <td
                        v-for="column in columns"
                        :key="column.key"
                        class="py-1.5 align-top"
                        :class="[compact ? 'px-2' : 'px-3', column.numeric ? 'whitespace-nowrap text-right tabular-nums' : 'break-words']"
                    >
                        {{ row[column.key] ?? '—' }}
                    </td>
                </tr>
                <tr v-if="!rows.length">
                    <td :colspan="columns.length" class="px-3 py-3 text-center text-muted-foreground">No answers yet.</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
