<?php

namespace App\Jobs;

use App\Mail\CustomDynamicMail;
use App\Models\User;
use App\Notifications\SystemBroadcastNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

class DispatchEmailStudioBroadcast implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 15;

    /**
     * @param  array<int, int>  $targetUserIds
     * @param  array<int, string>  $standaloneEmails
     */
    public function __construct(
        public array $targetUserIds,
        public array $standaloneEmails,
        public string $subjectText,
        public ?string $headlineText,
        public string $bodyText,
        public ?string $buttonLabel,
        public ?string $buttonUrl,
        public string $fallbackActionUrl,
    ) {
    }

    public function handle(): void
    {
        if (!empty($this->targetUserIds)) {
            User::query()
                ->select(['id', 'name', 'email', 'shop_name'])
                ->whereIn('id', $this->targetUserIds)
                ->chunkById(50, function ($users): void {
                    foreach ($users as $user) {
                        if (empty($user->email)) {
                            continue;
                        }

                        $replacements = [
                            '{user_name}' => $user->name,
                            '{shop_name}' => $user->shop_name ?? 'N/A',
                            '{site_name}' => 'LikhangKamay',
                            '{action_url}' => $this->buttonUrl ?? $this->fallbackActionUrl,
                        ];

                        try {
                            Mail::to($user->email)->send(new CustomDynamicMail(
                                subjectText: $this->subjectText,
                                headlineText: $this->headlineText,
                                bodyText: $this->bodyText,
                                buttonLabel: $this->buttonLabel,
                                buttonUrl: $this->buttonUrl,
                                replacements: $replacements
                            ));

                            Notification::send($user, new SystemBroadcastNotification(
                                subjectText: $this->subjectText,
                                bodyText: $this->bodyText,
                                headlineText: $this->headlineText,
                                buttonUrl: $this->buttonUrl,
                                buttonLabel: $this->buttonLabel
                            ));
                        } catch (\Throwable $e) {
                            Log::warning('Email studio broadcast failed for user', [
                                'user_id' => $user->id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                });
        }

        foreach ($this->standaloneEmails as $email) {
            $replacements = [
                '{user_name}' => 'Valued Member',
                '{shop_name}' => 'N/A',
                '{site_name}' => 'LikhangKamay',
                '{action_url}' => $this->buttonUrl ?? $this->fallbackActionUrl,
            ];

            try {
                Mail::to($email)->send(new CustomDynamicMail(
                    subjectText: $this->subjectText,
                    headlineText: $this->headlineText,
                    bodyText: $this->bodyText,
                    buttonLabel: $this->buttonLabel,
                    buttonUrl: $this->buttonUrl,
                    replacements: $replacements
                ));
            } catch (\Throwable $e) {
                Log::warning('Email studio broadcast failed for standalone email', [
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
