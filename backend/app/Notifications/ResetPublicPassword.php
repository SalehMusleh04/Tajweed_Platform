<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPublicPassword extends ResetPassword
{
    public function toMail($notifiable)
    {
        if (app()->getLocale() !== 'ar') return parent::toMail($notifiable);

        return (new MailMessage)->subject('استعادة كلمة المرور في تجويد')->greeting('مرحبًا بك في تجويد')
            ->line('استخدم الرابط لاختيار كلمة مرور جديدة لحسابك.')
            ->action('إعادة تعيين كلمة المرور', $this->resetUrl($notifiable))
            ->line('يمكنك تجاهل الرسالة إذا لم تطلب تغيير كلمة المرور.');
    }

    protected function resetUrl($notifiable)
    {
        return rtrim(config('cors.allowed_origins.0'), '/').'/reset-password?'.http_build_query([
            'token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset(),
        ], '', '&', PHP_QUERY_RFC3986);
    }
}
