<?php

namespace App\Modules\Fiscal\Models;

use App\Modules\Fiscal\Enums\DocumentType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Inutilização de uma faixa de numeração da NF-e ou da NFC-e (números pulados que nunca serão usados). O registro é
 * permanente: uma faixa homologada pela SEFAZ não pode ser desfeita.
 *
 * @property int $id
 * @property int $company_id
 * @property DocumentType $type
 * @property string $environment
 * @property string|null $issuer_document
 * @property int|null $year
 * @property int $series
 * @property int $initial_number
 * @property int $final_number
 * @property string $reason
 * @property string $status
 * @property string $provider
 * @property string|null $provider_reference
 * @property string|null $protocol
 * @property string|null $message
 * @property int $attempts
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $checked_at
 * @property string|null $xml_path
 * @property string|null $xml_sha256
 * @property string $idempotency_key
 * @property int|null $user_id
 * @property string|null $user_name
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class FiscalNumberDisablement extends Model
{
    /** Situações devolvidas pela Spedy (`DisabledInvoiceStatus`). */
    public const PROCESSING = 'inProcessing';

    public const REGISTERED = 'registered';

    public const REJECTED = 'rejected';

    public const ERROR = 'error';

    /** Sem resposta do provedor: pode ter sido recebida. Procurada no provedor antes de qualquer reenvio. */
    public const UNCONFIRMED = 'unconfirmed';

    protected $fillable = [
        'company_id', 'type', 'environment', 'issuer_document', 'year', 'series', 'initial_number', 'final_number', 'reason', 'status', 'provider',
        'provider_reference', 'protocol', 'message', 'attempts', 'sent_at', 'checked_at', 'xml_path', 'xml_sha256', 'idempotency_key', 'user_id', 'user_name',
    ];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Inutilizações de numeração não podem ser excluídas.'));
    }

    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'series' => 'integer',
            'initial_number' => 'integer',
            'final_number' => 'integer',
            'year' => 'integer',
            'attempts' => 'integer',
            'sent_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::REGISTERED => 'Homologada',
            self::PROCESSING => 'Em processamento',
            self::REJECTED => 'Rejeitada',
            self::ERROR => 'Erro no provedor',
            self::UNCONFIRMED => 'Sem confirmação',
            default => $this->status,
        };
    }

    /** Recusada ou sem confirmação: pode ser reenviada, com confirmação e (sem confirmação) após conferência. */
    public function canRetry(): bool
    {
        return in_array($this->status, [self::REJECTED, self::ERROR, self::UNCONFIRMED], true);
    }
}
