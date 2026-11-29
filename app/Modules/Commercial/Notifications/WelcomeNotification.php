<?php

namespace App\Modules\Commercial\Notifications;

use App\Models\User;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Boas-vindas do cadastro público, enviadas uma única vez quando o ambiente da empresa fica pronto
 * (a mensagem também confirma a criação da empresa, evitando dois e-mails ao mesmo tempo).
 */
class WelcomeNotification extends Notification implements ShouldQueue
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
            ->subject("Boas-vindas ao VetorFlex: a {$this->company->name} está pronta")
            ->greeting("Boas-vindas, {$notifiable->name}!")
            ->line("O ambiente da **{$this->company->name}** foi criado e já pode ser usado.");

        if ($this->applications !== []) {
            $message->line('Aplicações habilitadas: '.implode(', ', $this->applications).'.');
        }

        if ($this->company->trial_ends_at !== null) {
            $message->line('Seu período de teste vai até '.$this->company->trial_ends_at->setTimezone($this->company->timezone)->format('d/m/Y').'. Nenhuma cobrança é feita automaticamente.');
        }

        return $message
            ->action('Acessar o painel', route('dashboard'))
            ->line('No painel, cada aplicação mostra os primeiros passos. Em Pagamentos e Documentos Fiscais, a operação real só é liberada depois da configuração da conta da empresa no provedor.')
            ->line('Dúvidas? Responda este e-mail ou fale com a equipe comercial pela página do VetorFlex.');
    }
}
