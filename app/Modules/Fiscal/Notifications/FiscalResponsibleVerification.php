<?php

namespace App\Modules\Fiscal\Notifications;

use App\Models\User;
use App\Modules\Tenancy\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Confirmação do e-mail do responsável pela emissão fiscal, pedida só quando a empresa prepara a produção. O cadastro
 * inicial continua sem verificação obrigatória de e-mail.
 */
class FiscalResponsibleVerification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Company $company)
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
        $url = URL::temporarySignedRoute('fiscal.responsible.verify', now()->addMinutes(60), ['user' => $notifiable->id, 'hash' => sha1((string) $notifiable->email)]);

        return (new MailMessage)
            ->subject('Confirme seu e-mail para a emissão fiscal da '.$this->company->name)
            ->greeting("Olá, {$notifiable->name}!")
            ->line("Você foi indicado como responsável pela emissão de documentos fiscais da **{$this->company->name}** no VetorFlex.")
            ->line('Confirme que este e-mail é seu. A confirmação é um dos requisitos para a liberação da emissão em produção.')
            ->action('Confirmar e-mail', $url)
            ->line('O link vale por 60 minutos e só funciona com você conectado ao VetorFlex. Se não reconhece este pedido, ignore esta mensagem.');
    }
}
