<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ChildTransitionVerification extends Notification
{
    public function __construct(private string $link) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('تأكيد بريد حساب تجويد')->line('أكّد بريدك لتفعيل الدخول المستقل.')
            ->action('تأكيد البريد', $this->link)->line('تنتهي صلاحية الرابط بعد ساعة.');
    }
}
