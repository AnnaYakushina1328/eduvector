<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class AccountPasswordReset extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = rtrim(config('app.url'), '/').'/reset-password#'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], '', '&', PHP_QUERY_RFC3986);

        return (new MailMessage)
            ->subject('EduVector — восстановление пароля')
            ->greeting('Здравствуйте!')
            ->line('Получен запрос на восстановление доступа к вашей учётной записи EduVector.')
            ->action('Установить новый пароль', $url)
            ->line('Ссылка действительна '.config('auth.passwords.users.expire').' минут и может быть использована один раз.')
            ->line('Если вы не запрашивали восстановление, проигнорируйте это письмо.')
            ->salutation('EduVector');
    }
}
