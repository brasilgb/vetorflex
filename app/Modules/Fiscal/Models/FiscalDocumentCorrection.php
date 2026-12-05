<?php

namespace App\Modules\Fiscal\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Carta de correção (CC-e) de uma NF-e. Cada solicitação é um registro permanente. "Registrada" só com evidência do
 * provedor: o evento `correctionLetter` da nota, com protocolo da SEFAZ. O XML do evento (`procEventoNFe`) fica no
 * disco privado com SHA-256.
 *
 * @property int $id
 * @property int $company_id
 * @property int $fiscal_document_id
 * @property string $letter
 * @property string $status
 * @property int|null $sequence
 * @property string|null $provider_event_id
 * @property string|null $protocol
 * @property string|null $code
 * @property string|null $message
 * @property string|null $xml_path
 * @property string|null $xml_sha256
 * @property string|null $pdf_path
 * @property string|null $pdf_sha256
 * @property CarbonImmutable $requested_at
 * @property CarbonImmutable|null $checked_at
 * @property CarbonImmutable|null $registered_at
 * @property int|null $user_id
 * @property string|null $user_name
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read FiscalDocument|null $document
 */
class FiscalDocumentCorrection extends Model
{
    /** Aceita pelo provedor; aguardando o evento com protocolo. */
    public const PENDING = 'pending';

    /** Evento da SEFAZ com protocolo: vale como carta vigente. */
    public const REGISTERED = 'registered';

    /** Recusada pelo provedor ou pela SEFAZ. */
    public const REJECTED = 'rejected';

    /** Sem resposta do provedor: pode ter sido registrada. Só é liberada após conferência. */
    public const UNCONFIRMED = 'unconfirmed';

    /** Conferida no provedor depois do prazo e não localizada: não foi registrada. */
    public const NOT_FOUND = 'not_found';

    protected $fillable = [
        'company_id', 'fiscal_document_id', 'letter', 'status', 'sequence', 'provider_event_id', 'protocol', 'code', 'message', 'xml_path', 'xml_sha256',
        'pdf_path', 'pdf_sha256', 'requested_at', 'checked_at', 'registered_at', 'user_id', 'user_name',
    ];

    protected static function booted(): void
    {
        static::updating(function (FiscalDocumentCorrection $correction): void {
            // A carta registrada é evidência fiscal: texto, protocolo e evento não mudam depois do registro.
            if ($correction->getOriginal('status') === self::REGISTERED && $correction->isDirty(['letter', 'status', 'protocol', 'provider_event_id', 'sequence'])) {
                throw new LogicException('Carta de correção registrada não pode ser alterada.');
            }
        });
        static::deleting(fn () => throw new LogicException('Cartas de correção não podem ser excluídas.'));
    }

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'requested_at' => 'datetime',
            'checked_at' => 'datetime',
            'registered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<FiscalDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(FiscalDocument::class, 'fiscal_document_id');
    }

    /** Aguardando confirmação: impede nova carta da mesma nota até a conferência. */
    public function isOpen(): bool
    {
        return in_array($this->status, [self::PENDING, self::UNCONFIRMED], true);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::PENDING => 'Aguardando SEFAZ',
            self::REGISTERED => 'Registrada',
            self::REJECTED => 'Recusada',
            self::UNCONFIRMED => 'Sem confirmação',
            self::NOT_FOUND => 'Não registrada',
            default => $this->status,
        };
    }
}
