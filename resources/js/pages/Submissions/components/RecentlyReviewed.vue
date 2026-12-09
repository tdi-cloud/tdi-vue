<script setup lang="ts">
import { CheckCircle2, XCircle } from 'lucide-vue-next';
import { formatDateTime, relativeTime, type SubmissionsDashboard } from '../submissions';

/** The last five reviews in the current view. */
defineProps<{
    items: SubmissionsDashboard['recently_reviewed'];
}>();
</script>

<template>
    <div class="flex flex-col gap-2">
        <p v-if="!items.length" class="rounded-lg border border-dashed px-3 py-4 text-center text-xs text-muted-foreground">
            No reviewed submissions in this view yet.
        </p>

        <ol v-else class="flex flex-col" aria-label="Recently reviewed submissions">
            <li
                v-for="item in items"
                :key="item.id"
                class="flex items-start gap-2.5 border-b border-border/70 py-2.5 first:pt-0.5 last:border-0 last:pb-0.5"
            >
                <span
                    class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full"
                    :class="
                        item.status === 'Rejected'
                            ? 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300'
                            : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'
                    "
                >
                    <XCircle v-if="item.status === 'Rejected'" class="h-3.5 w-3.5" />
                    <CheckCircle2 v-else class="h-3.5 w-3.5" />
                    <span class="sr-only">{{ item.status }}</span>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-xs font-semibold text-foreground" :title="item.participant_name">{{ item.participant_name }}</p>
                    <p class="truncate text-[11px] text-muted-foreground" :title="item.requirement_title">{{ item.requirement_title }}</p>
                    <p class="mt-0.5 text-[11px] text-muted-foreground">
                        <span
                            :class="item.status === 'Rejected' ? 'text-red-700 dark:text-red-300' : 'text-emerald-700 dark:text-emerald-300'"
                            class="font-medium"
                        >
                            {{ item.status }}
                        </span>
                        <template v-if="item.reviewer_name"> by {{ item.reviewer_name }}</template>
                        ·
                        <time :datetime="item.reviewed_at ?? undefined" :title="formatDateTime(item.reviewed_at)">{{
                            relativeTime(item.reviewed_at)
                        }}</time>
                    </p>
                </div>
            </li>
        </ol>
    </div>
</template>
