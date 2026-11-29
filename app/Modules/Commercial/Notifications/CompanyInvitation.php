<?php

namespace App\Modules\Commercial\Notifications;

use App\Models\User;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Convite ao responsável de uma empresa cadastrada pela plataforma. O link usa o token de redefinição de senha
 * do Fortify (mesma validade e segurança); a tela mostra o texto de aceite de convite.
 */
class CompanyInvitation extends Notification
{
    use Queueable;

    public function __construct(private Company $company, private string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset(), 'convite' => 1]);
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject("Convite para acessar a {$this->company->name} no VetorFlex")
            ->greeting("Olá, {$notifiable->name}!")
            ->line("Você foi indicado como responsável pela empresa **{$this->company->name}** no VetorFlex, a plataforma de gestão modular da ".config('commercial.company.name').'.')
            ->line('Para aceitar o convite, crie a sua senha de acesso:')
            ->action('Aceitar convite e criar senha', $url)
            ->line("Por segurança, este link vale por {$minutes} minutos. Depois disso, use \"Esqueci minha senha\" na tela de login.")
            ->line('Se você não esperava este convite, ignore esta mensagem.');
    }
}
