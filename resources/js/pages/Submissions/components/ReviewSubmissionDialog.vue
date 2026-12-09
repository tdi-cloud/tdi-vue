<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { router } from '@inertiajs/vue3';
import { CheckCircle2, ClipboardCheck, Eye, FileText, LoaderCircle, Save, XCircle } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { capitalize, docTitle, fileName, fileUrl, formatDateTime, participantName, statusBadgeClass, type Submission } from '../submissions';

/**
 * Approve or reject one submission, with remarks for the participant.
 * Saves through the same PATCH submissions.review as before.
 */
const props = defineProps<{
    submission: Submission | null;
}>();

const open = defineModel<boolean>('open', { default: false });

const emit = defineEmits<{ (e: 'preview', submission: Submission): void }>();

const REMARKS_LIMIT = 2000;

const decision = ref<'Approved' | 'Rejected'>('Approved');
const remarks = ref('');
const processing = ref(false);
const errors = ref<{ status?: string; remarks?: string }>({});

const isReviewed = computed(() => !!props.submission && props.submission.status.toLowerCase() !== 'pending');

// Start from the saved decision (a pending one starts at Approved, as before) and its remarks.
watch(
    () => [open.value, props.submission] as const,
    ([isOpen, submission]) => {
        if (!isOpen || !submission) return;
        decision.value = submission.status.toLowerCase() === 'rejected' ? 'Rejected' : 'Approved';
        remarks.value = submission.remarks ?? '';
        errors.value = {};
    },
    { immediate: true },
);

const submit = () => {
    if (!props.submission) return;
    processing.value = true;
    router.patch(
        route('submissions.review', props.submission.id),
        { status: decision.value, remarks: remarks.value },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                open.value = false;
            },
            onError: (validationErrors) => {
                errors.value = validationErrors;
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};

const options = [
    {
        value: 'Approved' as const,
        label: 'Approve',
        hint: 'Counts toward their completed requirements',
        icon: CheckCircle2,
        checked:
            'peer-checked:border-emerald-600 peer-checked:bg-emerald-50 peer-checked:ring-1 peer-checked:ring-emerald-600/40 dark:peer-checked:border-emerald-400 dark:peer-checked:bg-emerald-500/10',
        iconChecked:
            'peer-checked:[&_.decision-icon]:bg-emerald-600 peer-checked:[&_.decision-icon]:text-white dark:peer-checked:[&_.decision-icon]:bg-emerald-500',
    },
    {
        value: 'Rejected' as const,
        label: 'Reject',
        hint: 'They see your remarks and can upload again',
        icon: XCircle,
        checked:
            'peer-checked:border-red-600 peer-checked:bg-red-50 peer-checked:ring-1 peer-checked:ring-red-600/40 dark:peer-checked:border-red-400 dark:peer-checked:bg-red-500/10',
        iconChecked:
            'peer-checked:[&_.decision-icon]:bg-red-600 peer-checked:[&_.decision-icon]:text-white dark:peer-checked:[&_.decision-icon]:bg-red-500',
    },
];
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[calc(100svh-2rem)] max-w-[calc(100vw-2rem)] overflow-y-auto !rounded-2xl sm:max-w-lg">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2">
                    <ClipboardCheck class="h-5 w-5 text-blue-600 dark:text-blue-400" />
                    {{ isReviewed ? 'Update review' : 'Review submission' }}
                </DialogTitle>
                <DialogDescription class="text-xs">
                    {{ submission ? participantName(submission) : '' }}
                    <template v-if="submission?.participant?.empcode"> · {{ submission.participant.empcode }}</template>
                </DialogDescription>
            </DialogHeader>

            <div v-if="submission" class="grid gap-4">
                <!-- Document -->
                <div class="flex items-start gap-3 rounded-xl border border-border bg-muted/50 p-3">
                    <span
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300"
                    >
                        <FileText class="h-4 w-4" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="break-words text-sm font-semibold text-foreground">
                            {{ docTitle(submission) }}
                            <span v-if="submission.requirement?.name" class="font-normal text-muted-foreground"
                                >— {{ submission.requirement.name }}</span
                            >
                        </p>
                        <p
                            v-if="fileName(submission)"
                            class="mt-0.5 truncate font-mono text-[11px] text-muted-foreground"
                            :title="fileName(submission) ?? undefined"
                        >
                            {{ fileName(submission) }}
                        </p>
                        <p v-else class="mt-0.5 text-[11px] text-muted-foreground">No file attached</p>
                        <p v-if="isReviewed" class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px] text-muted-foreground">
                            <span
                                class="inline-flex items-center rounded-full px-2 py-px font-semibold ring-1 ring-inset"
                                :class="statusBadgeClass(submission.status)"
                            >
                                {{ capitalize(submission.status) }}
                            </span>
                            <span v-if="submission.reviewed_by || submission.reviewed_at">
                                {{ submission.reviewed_by ? `by ${submission.reviewed_by}` : '' }}
                                {{ submission.reviewed_at ? `· ${formatDateTime(submission.reviewed_at)}` : '' }}
                            </span>
                        </p>
                    </div>
                    <Button
                        v-if="fileUrl(submission)"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-8 shrink-0 text-xs"
                        @click="emit('preview', submission)"
                    >
                        <Eye class="h-3.5 w-3.5" /> Preview
                    </Button>
                </div>

                <!-- Decision -->
                <fieldset class="grid gap-2">
                    <legend class="mb-2 text-xs font-medium">Decision <span class="text-red-500">*</span></legend>
                    <div class="grid grid-cols-2 gap-2.5">
                        <label v-for="option in options" :key="option.value" class="relative cursor-pointer">
                            <input v-model="decision" type="radio" name="review-decision" :value="option.value" class="peer sr-only" />
                            <span
                                class="flex h-full flex-col items-start gap-2 rounded-xl border-2 border-border bg-background p-3 transition-[background-color,border-color,box-shadow,transform] duration-150 hover:border-foreground/20 active:scale-[0.98] peer-focus-visible:ring-2 peer-focus-visible:ring-ring peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-background motion-reduce:transition-none motion-reduce:active:scale-100"
                                :class="[option.checked, option.iconChecked]"
                            >
                                <span
                                    class="decision-icon flex h-8 w-8 items-center justify-center rounded-full bg-muted text-muted-foreground transition-colors duration-150"
                                >
                                    <component :is="option.icon" class="h-[18px] w-[18px]" />
                                </span>
                                <span class="text-sm font-bold uppercase tracking-wide text-foreground">{{ option.label }}</span>
                                <span class="text-[11px] leading-snug text-muted-foreground">{{ option.hint }}</span>
                            </span>
                        </label>
                    </div>
                    <p v-if="errors.status" class="text-xs text-red-600 dark:text-red-400">{{ errors.status }}</p>
                </fieldset>

                <!-- Remarks -->
                <div class="grid gap-1.5">
                    <div class="flex items-baseline justify-between gap-2">
                        <Label for="review-remarks" class="text-xs">Reviewer remarks</Label>
                        <span class="text-[11px] tabular-nums text-muted-foreground">{{ remarks.length }}/{{ REMARKS_LIMIT }}</span>
                    </div>
                    <Textarea
                        id="review-remarks"
                        v-model="remarks"
                        :maxlength="REMARKS_LIMIT"
                        rows="3"
                        class="min-h-[5.5rem] resize-y text-sm"
                        :placeholder="
                            decision === 'Rejected' ? 'What needs to change, e.g. Needs revision on section 3' : 'Optional note for the participant'
                        "
                    />
                    <p class="text-[11px] text-muted-foreground">The participant sees these remarks in My Programs.</p>
                    <p v-if="errors.remarks" class="text-xs text-red-600 dark:text-red-400">{{ errors.remarks }}</p>
                </div>
            </div>

            <DialogFooter class="gap-2">
                <Button type="button" variant="outline" size="sm" @click="open = false">Cancel</Button>
                <Button
                    type="button"
                    size="sm"
                    class="bg-blue-600 text-white hover:bg-blue-700 dark:bg-blue-600 dark:hover:bg-blue-500"
                    :disabled="processing || !submission"
                    @click="submit"
                >
                    <LoaderCircle v-if="processing" class="h-3.5 w-3.5 animate-spin" />
                    <Save v-else class="h-3.5 w-3.5" />
                    {{ isReviewed ? 'Update Review' : 'Save Review' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
