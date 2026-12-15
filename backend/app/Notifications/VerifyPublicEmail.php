<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\URL;
use Illuminate\Notifications\Messages\MailMessage;

class VerifyPublicEmail extends VerifyEmail
{
    public function toMail($notifiable)
    {
        if (app()->getLocale() !== 'ar') return parent::toMail($notifiable);

        return (new MailMessage)->subject('تحقّق من بريدك في تجويد')->greeting('مرحبًا بك في تجويد')
            ->line('أكّد ملكية بريد حسابك باستخدام الرابط أدناه.')
            ->action('تأكيد البريد الإلكتروني', $this->verificationUrl($notifiable))
            ->line('يمكنك تجاهل الرسالة إذا لم تطلب التحقق.');
    }

    protected function verificationUrl($notifiable)
    {
        return URL::temporarySignedRoute('public.email.verify', now()->addMinutes(config('auth.verification.expire', 60)), [
            'id' => $notifiable->getKey(), 'hash' => sha1($notifiable->getEmailForVerification()),
        ]);
    }
}
