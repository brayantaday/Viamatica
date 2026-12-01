<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EnlaceRestablecimientoContrasena extends Notification
{
    use Queueable;

    public function __construct(private readonly string $token)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $urlFrontend = rtrim((string) config('app.frontend_url'), '/');
        $url = $urlFrontend.'/restablecer-contrasena?correo='
            .rawurlencode($notifiable->correo)
            .'&token='.rawurlencode($this->token);

        return (new MailMessage)
            ->subject('Restablecimiento de contraseña')
            ->greeting('Hola')
            ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta.')
            ->action('Restablecer contraseña', $url)
            ->line('El enlace se puede usar una sola vez y vence en 60 minutos.')
            ->line('Si no solicitaste este cambio, puedes ignorar este mensaje.');
    }
}
