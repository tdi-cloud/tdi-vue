<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router } from '@inertiajs/vue3';
import { CircleCheck, CircleDashed, CircleX, LoaderCircle, Paperclip, Save, UserCog } from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { participantName, type Submission } from '../submissions';

/**
 * Edit the participant's attendance for the submission's batch: Complete
 * needs the hours, Absent needs a justification memo (unless one is already
 * on file). Saves through the same POST participants.attendance as before.
 */
const props = defineProps<{
    submission: Submission | null;
}>();

const open = defineModel<boolean>('open', { default: false });

type Attendance = 'Pending' | 'Complete' | 'Absent';

const status = ref<Attendance>('Pending');
const hours = ref('');
const file = ref<File | null>(null);
const processing = ref(false);
const errors = ref<{ hours?: string; justification?: string; attendance?: string }>({});

watch(
    () => [open.value, props.submission] as const,
    ([isOpen, submission]) => {
        if (!isOpen || !submission) return;
        const current = (
            ['Pending', 'Complete', 'Absent'].includes(submission.participant?.attendance ?? '') ? submission.participant!.attendance : 'Pending'
        ) as Attendance;
        status.value = current;
        hours.value =
            current === 'Complete' && submission.participant?.hours ? String(submission.participant.hours) : String(submission.batch?.hours ?? '');
        file.value = null;
        errors.value = {};
    },
    { immediate: true },
);

const onFileChange = (e: Event) => {
    file.value = (e.target as HTMLInputElement).files?.[0] ?? null;
};

const submit = () => {
    const submission = props.submission;
    if (!submission?.participant) return;
    errors.value = {};

    if (status.value === 'Complete') {
        const h = Number(hours.value);
        if (!hours.value || isNaN(h) || h <= 0) {
            errors.value.hours = 'Please enter the completed hours.';
            return;
        }
    }

    if (status.value === 'Absent' && !file.value && !submission.participant.justification) {
        errors.value.justification = 'Please upload the justification memo for the absence.';
        return;
    }

    processing.value = true;
    router.post(
        route('participants.attendance', submission.participant.id),
        {
            attendance: status.value,
            hours: status.value === 'Complete' ? hours.value : 0,
            justification: status.value === 'Absent' ? file.value : null,
        },
        {
            forceFormData: true,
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

const choices = [
    {
        value: 'Pending' as const,
        icon: CircleDashed,
        checked:
            'peer-checked:border-amber-500 peer-checked:bg-amber-50 peer-checked:text-amber-800 dark:peer-checked:border-amber-400 dark:peer-checked:bg-amber-500/10 dark:peer-checked:text-amber-300',
    },
    {
        value: 'Complete' as const,
        icon: CircleCheck,
        checked:
            'peer-checked:border-emerald-600 peer-checked:bg-emerald-50 peer-checked:text-emerald-800 dark:peer-checked:border-emerald-400 dark:peer-checked:bg-emerald-500/10 dark:peer-checked:text-emerald-300',
    },
    {
        value: 'Absent' as const,
        icon: CircleX,
        checked:
            'peer-checked:border-red-600 peer-checked:bg-red-50 peer-checked:text-red-800 dark:peer-checked:border-red-400 dark:peer-checked:bg-red-500/10 dark:peer-checked:text-red-300',
    },
];
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-w-[calc(100vw-2rem)] !rounded-2xl sm:max-w-md">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2"
                    ><UserCog class="h-5 w-5 text-blue-600 dark:text-blue-400" /> Edit attendance</DialogTitle
                >
                <DialogDescription class="text-xs">
                    {{ submission ? participantName(submission) : '' }}
                    <template v-if="submission?.batch?.batch"> · {{ submission.batch.batch }}</template>
                </DialogDescription>
            </DialogHeader>

            <div class="grid gap-4">
                <fieldset>
                    <legend class="mb-2 text-xs font-medium">Attendance <span class="text-red-500">*</span></legend>
                    <div class="grid grid-cols-3 gap-2">
                        <label v-for="choice in choices" :key="choice.value" class="cursor-pointer">
                            <input v-model="status" type="radio" name="attendance-status" :value="choice.value" class="peer sr-only" />
                            <span
                                class="flex flex-col items-center gap-1 rounded-lg border-2 border-border bg-background px-2 py-2.5 text-xs font-semibold text-muted-foreground transition-colors duration-150 hover:border-foreground/20 peer-focus-visible:ring-2 peer-focus-visible:ring-ring peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-background motion-reduce:transition-none"
                                :class="choice.checked"
                            >
                                <component :is="choice.icon" class="h-4 w-4" />
                                {{ choice.value }}
                            </span>
                        </label>
                    </div>
                </fieldset>

                <div v-if="status === 'Complete'" class="grid gap-1.5">
                    <Label for="attendance-hours" class="text-xs">Completed hours <span class="text-red-500">*</span></Label>
                    <div class="relative">
                        <Input
                            id="attendance-hours"
                            v-model="hours"
                            class="h-9 pr-12 text-sm tabular-nums"
                            type="number"
                            step="0.5"
                            min="0.5"
                            :aria-invalid="!!errors.hours"
                            aria-describedby="attendance-hours-hint"
                        />
                        <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs text-muted-foreground">hrs</span>
                    </div>
                    <p id="attendance-hours-hint" class="text-[11px] text-muted-foreground">
                        <template v-if="submission?.batch?.hours">The batch runs {{ submission.batch.hours }} hours.</template>
                        <template v-else>Hours the participant completed in this batch.</template>
                    </p>
                    <p v-if="errors.hours" class="text-xs text-red-600 dark:text-red-400">{{ errors.hours }}</p>
                </div>

                <div v-if="status === 'Absent'" class="grid gap-1.5">
                    <Label for="attendance-justification" class="text-xs">
                        Justification memo
                        <span v-if="!submission?.participant?.justification" class="text-red-500">*</span>
                    </Label>
                    <p v-if="submission?.participant?.justification && !file" class="flex items-center gap-1 text-[11px] text-muted-foreground">
                        <Paperclip class="h-3 w-3" /> A memo is already on file. Choose a file only to replace it.
                    </p>
                    <input
                        id="attendance-justification"
                        type="file"
                        accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                        class="w-full min-w-0 rounded-md border border-input bg-background p-1 text-xs text-muted-foreground file:mr-2 file:cursor-pointer file:rounded-md file:border-0 file:bg-muted file:px-2.5 file:py-1 file:text-xs file:font-medium file:text-foreground hover:file:bg-muted/80 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        :aria-invalid="!!errors.justification"
                        @change="onFileChange"
                    />
                    <p class="text-[11px] text-muted-foreground">PDF, Word or image.</p>
                    <p v-if="errors.justification" class="text-xs text-red-600 dark:text-red-400">{{ errors.justification }}</p>
                </div>

                <p v-if="errors.attendance" class="text-xs text-red-600 dark:text-red-400">{{ errors.attendance }}</p>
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
                    Save Attendance
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
