<?php

namespace App\Support\PublicForms;

use App\Mail\PublicFormResponseReceivedMail;
use App\Models\PublicFormResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails employees the confirmation of their public form response: right
 * after they submit it, or later when an admin resends one that didn't go out.
 */
final class PublicFormConfirmation
{
    /**
     * Sends the confirmation right away. A failed email doesn't undo the
     * response: it's logged and stays marked as not sent.
     */
    public function send(PublicFormResponse $response, PublicFormDefinition $definition): bool
    {
        try {
            Mail::to($response->email)->send(new PublicFormResponseReceivedMail($response, $definition));
        } catch (Throwable $e) {
            Log::error('Failed to send public form confirmation email', [
                'public_form_response_id' => $response->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        $response->update(['confirmation_sent_at' => now()]);

        return true;
    }
}
