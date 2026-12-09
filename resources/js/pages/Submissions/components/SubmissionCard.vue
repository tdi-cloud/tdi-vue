<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import {
    AlarmClockMinus,
    Building2,
    CalendarClock,
    CalendarCog,
    ClipboardCheck,
    ClipboardPen,
    Clock3,
    Eye,
    FileText,
    Layers,
    LoaderCircle,
    MessageSquareText,
    Pencil,
    StickyNote,
    Trash2,
    UserCog,
    UserPlus,
} from 'lucide-vue-next';
import { computed } from 'vue';
import {
    capitalize,
    docTitle,
    fileUrl,
    formatDate,
    formatDateTime,
    isLate,
    participantName,
    statusAccentClass,
    statusBadgeClass,
    type Submission,
} from '../submissions';

/**
 * One submission, read as who → which document → when → actions. Status and
 * attendance look different on purpose: status is a badge, attendance a
 * labeled control that opens its editor.
 */
const props = defineProps<{
    submission: Submission;
    removing: boolean;
}>();

const emit = defineEmits<{
    (e: 'review', submission: Submission): void;
    (e: 'preview', submission: Submission): void;
    (e: 'attendance', submission: Submission): void;
    (e: 'edit-date', submission: Submission): void;
    (e: 'remove', submission: Submission): void;
}>();

const s = computed(() => props.submission);
const isReviewed = computed(() => s.value.status.toLowerCase() !== 'pending');
const attendance = computed(() => s.value.participant?.attendance ?? 'Pending');
const initials = computed(
    () =>
        s.value.participant?.employee?.initials ||
        participantName(s.value)
            .split(/\s+/)
            .map((part) => part.charAt(0))
            .join('')
            .slice(0, 2)
            .toUpperCase(),
);

const attendanceTone = computed(() => {
    switch (attendance.value) {
        case 'Complete':
            return 'text-emerald-700 dark:text-emerald-300';
        case 'Absent':
            return 'text-red-700 dark:text-red-300';
        default:
            return 'text-amber-700 dark:text-amber-300';
    }
});

const iconButton =
    'inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-muted-foreground outline-none transition-colors hover:bg-blue-100 hover:text-blue-700 focus-visible:ring-2 focus-visible:ring-ring dark:hover:bg-blue-500/15 dark:hover:text-blue-300';
</script>

<template>
    <article
        class="group/card relative isolate overflow-hidden rounded-xl border border-border bg-card shadow-[var(--tdi-shadow)] transition-[box-shadow,transform,border-color] duration-200 hover:-translate-y-px hover:border-foreground/15 hover:shadow-[var(--tdi-shadow-hover)] motion-reduce:transition-none motion-reduce:hover:translate-y-0"
        :aria-label="`${participantName(s)} — ${docTitle(s)}, ${capitalize(s.status)}`"
    >
        <span class="absolute inset-y-0 left-0 w-1" :class="statusAccentClass(s.status)" aria-hidden="true" />

        <div class="flex flex-col gap-4 p-4 pl-5 lg:flex-row lg:items-start lg:gap-6">
            <div class="flex min-w-0 flex-1 flex-col gap-3">
                <!-- WHO -->
                <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
                    <div class="flex min-w-0 items-center gap-3">
                        <span
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-blue-50 text-xs font-semibold text-blue-700 ring-1 ring-inset ring-blue-600/10 dark:bg-blue-500/15 dark:text-blue-200 dark:ring-blue-400/20"
                            aria-hidden="true"
                        >
                            {{ initials }}
                        </span>
                        <div class="min-w-0">
                            <p class="break-words text-[15px] font-semibold leading-snug text-foreground">{{ participantName(s) }}</p>
                            <p class="font-mono text-xs text-muted-foreground">{{ s.participant?.empcode }}</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5">
                        <span
                            class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold ring-1 ring-inset"
                            :class="statusBadgeClass(s.status)"
                        >
                            {{ capitalize(s.status) }}
                        </span>
                        <span
                            v-if="isLate(s)"
                            class="inline-flex items-center gap-1 rounded-full bg-red-50 px-2.5 py-0.5 text-[11px] font-semibold text-red-700 ring-1 ring-inset ring-red-600/20 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-400/25"
                        >
                            <AlarmClockMinus class="h-3 w-3" /> Late
                        </span>
                    </div>
                </div>

                <!-- WHAT DOCUMENT -->
                <div class="min-w-0">
                    <p class="flex items-start gap-1.5 text-sm font-semibold text-foreground">
                        <FileText class="mt-0.5 h-4 w-4 shrink-0 text-blue-600 dark:text-blue-400" />
                        <span class="min-w-0 break-words">
                            {{ docTitle(s) }}
                            <span v-if="s.requirement?.name" class="font-normal text-muted-foreground">— {{ s.requirement?.name }}</span>
                        </span>
                    </p>
                    <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 pl-[22px] text-xs text-muted-foreground">
                        <span v-if="s.program?.title" class="inline-flex min-w-0 items-start gap-1">
                            <Building2 class="mt-px h-3.5 w-3.5 shrink-0" />
                            <span class="break-words font-medium text-blue-700 dark:text-blue-300">{{ s.program?.title }}</span>
                        </span>
                        <span v-if="s.batch?.batch" class="inline-flex items-center gap-1">
                            <Layers class="h-3.5 w-3.5 shrink-0" />
                            {{ s.batch?.batch }}
                        </span>
                    </div>
                </div>

                <!-- WHEN -->
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 rounded-lg bg-muted/70 px-3 py-1.5 text-xs text-muted-foreground">
                    <span class="inline-flex items-center gap-1">
                        <CalendarClock class="h-3.5 w-3.5 shrink-0" />
                        Submitted
                        <span class="font-semibold text-foreground">{{ formatDateTime(s.submitted_at) }}</span>
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <button type="button" :class="iconButton" aria-label="Edit submission date" @click="emit('edit-date', s)">
                                    <CalendarCog class="h-3.5 w-3.5" />
                                </button>
                            </TooltipTrigger>
                            <TooltipContent>Edit submission date</TooltipContent>
                        </Tooltip>
                    </span>
                    <span v-if="s.requirement?.due_date" class="inline-flex items-center gap-1">
                        <Clock3 class="h-3.5 w-3.5 shrink-0" />
                        Due <span class="font-medium text-foreground">{{ formatDate(s.requirement.due_date) }}</span>
                    </span>
                    <span v-if="s.added_by" class="inline-flex min-w-0 items-center gap-1">
                        <UserPlus class="h-3.5 w-3.5 shrink-0" />
                        Added by <span class="break-words font-medium text-foreground">{{ s.added_by }}</span>
                    </span>
                </div>

                <!-- Attendance: a labeled control, not a status badge -->
                <div>
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-md border border-dashed border-border bg-background px-2 py-1 text-xs outline-none transition-colors hover:border-blue-400 hover:bg-blue-50/60 focus-visible:ring-2 focus-visible:ring-ring dark:hover:border-blue-400/60 dark:hover:bg-blue-500/10"
                                :aria-label="`Attendance: ${attendance}. Edit attendance`"
                                @click="emit('attendance', s)"
                            >
                                <UserCog class="h-3.5 w-3.5 text-muted-foreground" />
                                <span class="text-muted-foreground">Attendance:</span>
                                <span class="font-semibold" :class="attendanceTone">{{ attendance }}</span>
                                <Pencil class="h-3 w-3 text-muted-foreground/70" />
                            </button>
                        </TooltipTrigger>
                        <TooltipContent>Edit attendance, hours or justification</TooltipContent>
                    </Tooltip>
                </div>

                <!-- Submitter notes / reviewer remarks -->
                <div v-if="s.notes || s.remarks" class="grid gap-2" :class="s.notes && s.remarks ? 'xl:grid-cols-2' : ''">
                    <div v-if="s.notes" class="rounded-lg border border-border bg-background/60 px-3 py-2">
                        <p class="flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-[0.1em] text-muted-foreground">
                            <StickyNote class="h-3 w-3" /> Submitter notes
                        </p>
                        <p class="mt-1 whitespace-pre-line break-words text-xs leading-relaxed text-foreground/90">{{ s.notes }}</p>
                    </div>
                    <div
                        v-if="s.remarks"
                        class="rounded-lg border border-l-[3px] border-blue-200 border-l-blue-600 bg-blue-50/70 px-3 py-2 dark:border-blue-400/25 dark:border-l-blue-400 dark:bg-blue-500/10"
                    >
                        <p class="flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-[0.1em] text-blue-800 dark:text-blue-300">
                            <MessageSquareText class="h-3 w-3" /> Reviewer remarks
                            <span v-if="s.reviewed_by" class="truncate font-medium normal-case tracking-normal text-muted-foreground"
                                >— {{ s.reviewed_by }}</span
                            >
                        </p>
                        <p class="mt-1 whitespace-pre-line break-words text-xs leading-relaxed text-foreground/90">{{ s.remarks }}</p>
                    </div>
                </div>
            </div>

            <!-- ACTIONS -->
            <div class="flex items-center gap-2 border-t border-border/70 pt-3 lg:w-36 lg:shrink-0 lg:flex-col lg:items-stretch lg:border-0 lg:pt-0">
                <Button
                    size="sm"
                    class="h-9 flex-1 bg-blue-600 text-xs font-semibold text-white shadow-sm hover:bg-blue-700 active:scale-[0.98] motion-reduce:active:scale-100 dark:bg-blue-600 dark:hover:bg-blue-500 lg:flex-none"
                    @click="emit('review', s)"
                >
                    <ClipboardPen v-if="isReviewed" class="h-3.5 w-3.5" />
                    <ClipboardCheck v-else class="h-3.5 w-3.5" />
                    {{ isReviewed ? 'Update Review' : 'Review' }}
                </Button>
                <Button
                    v-if="fileUrl(s)"
                    variant="outline"
                    size="sm"
                    class="h-9 flex-1 text-xs active:scale-[0.98] motion-reduce:active:scale-100 lg:flex-none"
                    @click="emit('preview', s)"
                >
                    <Eye class="h-3.5 w-3.5" /> View PDF
                </Button>
                <Tooltip>
                    <TooltipTrigger as-child>
                        <Button
                            variant="ghost"
                            size="sm"
                            class="h-9 w-9 shrink-0 p-0 text-muted-foreground hover:bg-red-50 hover:text-red-700 focus-visible:ring-red-500 dark:hover:bg-red-500/10 dark:hover:text-red-300 lg:self-end"
                            :disabled="removing"
                            aria-label="Remove submission"
                            @click="emit('remove', s)"
                        >
                            <LoaderCircle v-if="removing" class="h-4 w-4 animate-spin" />
                            <Trash2 v-else class="h-4 w-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent>Remove submission and its file</TooltipContent>
                </Tooltip>
            </div>
        </div>
    </article>
</template>
