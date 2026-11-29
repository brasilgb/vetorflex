<?php

namespace App\Modules\Commercial\Notifications;

use App\Models\User;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso de encerramento do período de teste (enviado uma vez por empresa). */
class TrialEndedNotification extends Notification implements ShouldQueue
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
        return (new MailMessage)
            ->subject("O período de teste da {$this->company->name} terminou")
            ->greeting("Olá, {$notifiable->name}!")
            ->line("O período de teste da **{$this->company->name}** no VetorFlex terminou.")
            ->line('Seus dados estão preservados e podem ser consultados normalmente. Para voltar a registrar vendas, compras, movimentações e demais operações, contrate as aplicações com a nossa equipe.')
            ->action('Contratar o VetorFlex', route('home').'#contato')
            ->line('Nenhuma cobrança é feita automaticamente.');
    }
}
