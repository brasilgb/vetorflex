<?php

namespace App\Modules\Commercial\Notifications;

use App\Models\User;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Confirmação de contratação registrada pela plataforma (primeira contratação da empresa). */
class ContractConfirmedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $applications */
    public function __construct(public Company $company, public array $applications)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject("Contratação confirmada: {$this->company->name}")
            ->greeting("Olá, {$notifiable->name}!")
            ->line("A contratação do VetorFlex para a **{$this->company->name}** foi registrada. Obrigado pela confiança!");

        if ($this->applications !== []) {
            $message->line('Aplicações contratadas: '.implode(', ', $this->applications).'.');
        }

        return $message
            ->line('Todas as operações estão liberadas. As condições comerciais seguem o que foi combinado com a nossa equipe.')
            ->action('Acessar o painel', route('dashboard'));
    }
}
