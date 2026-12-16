import { httpErrorMessage } from '@/lib/http';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';

/** As App\Support\PublicForms\PublicFormConfirmation::sendBatch() returns it. */
interface ResendBatch {
    sent: number;
    failed: number;
    last_id: number;
    remaining: number;
    /** Why sending can't go on, e.g. the mail server keeps refusing. */
    problem: string | null;
}

/**
 * "Resend All" of a public form's unsent confirmation emails. The server sends
 * a small batch per request and this asks for the next one until the list is
 * done, so a long list never times out and needs no queue worker. Leaving the
 * page stops it; whatever wasn't sent stays in the list.
 */
export function useResendAllEmails(formSlug: string) {
    const isRunning = ref(false);
    const isStopping = ref(false);
    const progress = reactive({ total: 0, sent: 0, failed: 0 });
    /** Set once a run ends, until it's dismissed or the next run starts. */
    const result = ref<{ stopped: boolean; problem: string | null } | null>(null);
    let hasLeftPage = false;

    const percentage = computed(() => (progress.total ? Math.min(100, Math.round(((progress.sent + progress.failed) / progress.total) * 100)) : 0));

    function warnBeforeLeaving(event: BeforeUnloadEvent): void {
        event.preventDefault();
    }

    /** Emails everyone in the list: the unsent ones that match the search. */
    async function start(search: string, total: number): Promise<void> {
        if (isRunning.value) return;

        Object.assign(progress, { total, sent: 0, failed: 0 });
        result.value = null;
        isStopping.value = false;
        isRunning.value = true;
        window.addEventListener('beforeunload', warnBeforeLeaving);

        let afterId = 0;
        let remaining = total;
        let problem: string | null = null;

        try {
            while (remaining > 0 && problem === null && !isStopping.value) {
                const { data } = await axios.post<ResendBatch>(
                    route('public-forms.admin.responses.resend-confirmations', formSlug),
                    { search, after_id: afterId },
                    { silentErrors: true },
                );
                progress.sent += data.sent;
                progress.failed += data.failed;
                afterId = data.last_id;
                remaining = data.remaining;
                problem = data.problem;
            }
        } catch (error) {
            problem = httpErrorMessage(error);
        }

        window.removeEventListener('beforeunload', warnBeforeLeaving);
        result.value = { stopped: isStopping.value && remaining > 0, problem };
        isRunning.value = false;

        // Refreshes the list and every count; the sent ones leave the list.
        if (!hasLeftPage) router.reload();
    }

    function stop(): void {
        isStopping.value = true;
    }

    function dismiss(): void {
        result.value = null;
    }

    onBeforeUnmount(() => {
        hasLeftPage = true;
        stop();
    });

    return { isRunning, isStopping, progress, percentage, result, start, stop, dismiss };
}
