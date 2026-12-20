<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emails a one-time code (views/emails/otp). Sent right after the response by
 * default, so no queue worker is needed (OTP_MAIL_CONNECTION).
 */
class OtpCodeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $code,
        public readonly string $purpose = 'login',
        public readonly int $ttlMinutes = 10,
    ) {
        $this->onConnection(config('dholpur.otp.mail_connection'));
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $text = $this->purpose === 'password' ? [
            'heading' => 'Set your password',
            'intro' => 'Use the code below to set or reset your DholpurFresh password.',
            'ignore' => 'If you did not ask for this, ignore this email; your password stays the same.',
        ] : [
            'heading' => 'Your sign-in code',
            'intro' => 'Use the code below to sign in to your DholpurFresh account.',
            'ignore' => 'If you did not try to sign in, you can ignore this email.',
        ];

        return (new MailMessage)
            ->subject($this->purpose === 'password' ? 'Your DholpurFresh password code' : 'Your DholpurFresh sign-in code')
            ->view(['html' => 'emails.otp', 'text' => 'emails.otp-text'], $text + [
                'name' => $notifiable->name,
                'code' => $this->code,
                'ttlMinutes' => $this->ttlMinutes,
            ]);
    }
}
