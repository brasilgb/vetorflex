<?php

namespace App\Modules\Commercial\Notifications;

use App\Models\User;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso de que o período de teste está terminando (enviado uma vez por empresa, pela rotina diária). */
class TrialEndingNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Company $company) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $ends = $this->company->trial_ends_at?->setTimezone($this->company->timezone);

        return (new MailMessage)
            ->subject("O teste da {$this->company->name} termina em breve")
            ->greeting("Olá, {$notifiable->name}!")
            ->line("O período de teste da **{$this->company->name}** no VetorFlex termina em ".($ends?->format('d/m/Y \à\s H:i') ?? 'breve').'.')
            ->line('Depois disso, os dados continuam guardados e disponíveis para consulta, mas novas operações ficam bloqueadas até a contratação.')
            ->line('Nenhuma cobrança é feita automaticamente. Para continuar, fale com a nossa equipe comercial.')
            ->action('Falar com a equipe comercial', route('home').'#contato');
    }
}
