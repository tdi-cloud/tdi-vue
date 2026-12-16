<?php

namespace App\Support\PublicForms;

use App\Mail\PublicFormResponseReceivedMail;
use App\Models\PublicForm;
use App\Models\PublicFormResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Emails employees the confirmation of their public form response: right
 * after they submit it, or later when an admin resends the ones that didn't
 * go out.
 */
final class PublicFormConfirmation
{
    /** Emails per request of "Resend All"; the page asks for the next batch until the list is done. */
    public const BATCH_SIZE = 10;

    /** A slow mail server ends the batch early, so the request doesn't time out. */
    public const BATCH_SECONDS = 20;

    /** This many failures in a row mean the mail server is the problem, not one address. */
    public const MAX_FAILURES_IN_A_ROW = 3;

    /**
     * Sends the confirmation right away. A failed email doesn't undo the
     * response: it's logged and stays marked as not sent.
     */
    public function send(PublicFormResponse $response, PublicFormDefinition $definition): bool
    {
        return $this->deliver($response, $definition) === null;
    }

    /**
     * Sends the next unsent confirmations, oldest response first. One failed
     * email doesn't stop the rest, but a mail server that keeps failing does.
     *
     * @param  Builder<PublicFormResponse>  $unsent  the responses to email, without an order or a limit
     * @param  int  $afterId  the `last_id` of the batch before, so a failed email isn't tried again in the same run
     * @return array{sent: int, failed: int, last_id: int, remaining: int, problem: string|null}
     */
    public function sendBatch(Builder $unsent, PublicForm $form, int $afterId = 0): array
    {
        $definition = $form->definition();
        $startedAt = microtime(true);
        $sent = 0;
        $failed = 0;
        $failuresInARow = 0;
        $problem = null;

        foreach ((clone $unsent)->where('id', '>', $afterId)->orderBy('id')->limit(self::BATCH_SIZE)->pluck('id') as $id) {
            $afterId = $id;
            // Read again just before sending: another admin may have resent or deleted it since.
            $response = PublicFormResponse::whereNull('confirmation_sent_at')->find($id);

            if ($response === null) {
                continue;
            }

            $response->setRelation('form', $form);
            $error = $this->deliver($response, $definition);

            if ($error === null) {
                $sent++;
                $failuresInARow = 0;
            } else {
                $failed++;
                $failuresInARow++;
            }

            $isOutOfTime = microtime(true) - $startedAt >= self::BATCH_SECONDS;

            if ($failuresInARow >= self::MAX_FAILURES_IN_A_ROW || ($isOutOfTime && $sent === 0 && $failed > 0)) {
                $problem = $error;
            }

            if ($problem !== null || $isOutOfTime) {
                break;
            }
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'last_id' => $afterId,
            'remaining' => (clone $unsent)->where('id', '>', $afterId)->count(),
            'problem' => $problem,
        ];
    }

    /**
     * Returns a short reason when the email fails, or null when it went out.
     */
    private function deliver(PublicFormResponse $response, PublicFormDefinition $definition): ?string
    {
        try {
            Mail::to($response->email)->send(new PublicFormResponseReceivedMail($response, $definition));
        } catch (Throwable $e) {
            Log::error('Failed to send public form confirmation email', [
                'public_form_response_id' => $response->id,
                'error' => $e->getMessage(),
            ]);

            return Str::limit(strtok($e->getMessage(), "\n") ?: 'The mail server did not accept the message.', 200);
        }

        $response->update(['confirmation_sent_at' => now()]);

        return null;
    }
}
