<?php

namespace App\Modules\Commercial\Notifications;

use App\Models\User;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Confirmação de criação de empresa feita pela plataforma (RootAdmin) para um responsável que já tem conta. */
class CompanyCreatedNotification extends Notification implements ShouldQueue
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
            ->subject("Empresa {$this->company->name} criada no VetorFlex")
            ->greeting("Olá, {$notifiable->name}!")
            ->line("A equipe do VetorFlex criou a empresa **{$this->company->name}** e indicou você como responsável.");

        if ($this->applications !== []) {
            $message->line('Aplicações habilitadas: '.implode(', ', $this->applications).'.');
        }

        if ($this->company->trial_ends_at !== null) {
            $message->line('Período de teste até '.$this->company->trial_ends_at->setTimezone($this->company->timezone)->format('d/m/Y').'.');
        }

        return $message
            ->action('Acessar o painel', route('dashboard'))
            ->line('Se você não reconhece esta empresa, avise a equipe comercial respondendo este e-mail.');
    }
}
