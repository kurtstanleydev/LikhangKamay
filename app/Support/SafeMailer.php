<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SafeMailer
{
    /**
     * Dispatch a transactional mailable silently without crashing the calling flow.
     * Automatically queues in production when an async queue driver is active.
     *
     * @param  array<string, mixed>  $extraContext
     */
    public static function sendSilently(
        string $recipient,
        Mailable $mailable,
        string $context = 'transactional_mail',
        array $extraContext = []
    ): void {
        if (trim($recipient) === '') {
            return;
        }

        try {
            $mailer = Mail::to($recipient);
            if (app()->environment('production') && config('queue.default') !== 'sync') {
                $mailer->queue($mailable);
            } else {
                $mailer->send($mailable);
            }
        } catch (\Throwable $exception) {
            report($exception);
            Log::error('Transactional mail send failed.', [
                'context' => $context,
                'recipient' => $recipient,
                'message' => $exception->getMessage(),
                ...$extraContext,
            ]);
        }
    }
}
