<?php

namespace App\Modules\Fiscal\Providers;

use App\Modules\Fiscal\Data\FiscalCapabilities;
use App\Modules\Fiscal\Data\ProviderDocument;
use App\Modules\Fiscal\Enums\DocumentType;
use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalSetting;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Contrato dos provedores de documentos fiscais. Os módulos comerciais nunca dependem de um provedor específico;
 * cada provedor declara as capacidades implementadas e lança `FiscalProviderException` nas demais.
 */
interface FiscalProvider
{
    public function identifier(): string;

    public function name(): string;

    public function capabilities(): FiscalCapabilities;

    /** Diagnóstico da conta da plataforma, sem efeito colateral. */
    public function testPlatform(): void;

    /** Cadastra (ou atualiza) a empresa como emissora e envia as configurações de emissão. */
    public function registerIssuer(FiscalSetting $setting): FiscalSetting;

    /** @return array{subject: string|null, expires_at: CarbonImmutable} */
    public function uploadCertificate(FiscalSetting $setting, string $contents, string $password): array;

    /**
     * Dados que o provedor exige para o documento, já validados.
     *
     * @return array<string, mixed>
     *
     * @throws FiscalValidationException
     */
    public function payload(FiscalDocument $document, FiscalSetting $setting): array;

    /** @param array<string, mixed> $payload */
    public function transmit(FiscalSetting $setting, FiscalDocument $document, array $payload): ProviderDocument;

    /** Consulta sem acionar a autoridade fiscal; localiza pelo identificador de integração se ainda não houver referência. */
    public function find(FiscalSetting $setting, FiscalDocument $document): ?ProviderDocument;

    public function cancel(FiscalSetting $setting, FiscalDocument $document, string $reason): ProviderDocument;

    /** Carta de correção (somente NF-e autorizada). A SEFAZ considera apenas a mais recente, que substitui as demais. */
    public function correct(FiscalSetting $setting, FiscalDocument $document, string $letter): void;

    /**
     * Eventos de carta de correção da nota no provedor (evidência do registro na SEFAZ), dos mais recentes para os
     * mais antigos.
     *
     * @return list<array{id: string, date: CarbonImmutable|null, protocol: string|null, code: string|null, message: string|null, has_xml: bool}>
     */
    public function correctionEvents(FiscalSetting $setting, FiscalDocument $document): array;

    /** XML (`procEventoNFe`) ou PDF de uma carta de correção registrada. */
    public function correctionFile(FiscalSetting $setting, FiscalDocument $document, string $eventId, string $format): string;

    /**
     * Inutilização de uma faixa de numeração da NF-e ou da NFC-e.
     *
     * @return array{reference: string|null, status: string, protocol: string|null, message: string|null, series: int|null, initial_number: int|null, final_number: int|null, environment: string|null}
     */
    public function disableNumbers(FiscalSetting $setting, DocumentType $type, int $series, int $from, int $until, string $reason): array;

    /**
     * Situação atual de uma inutilização já identificada no provedor.
     *
     * @return array{reference: string|null, status: string, protocol: string|null, message: string|null, series: int|null, initial_number: int|null, final_number: int|null, environment: string|null}
     */
    public function findDisablement(FiscalSetting $setting, DocumentType $type, string $reference): array;

    /**
     * Inutilizações solicitadas desde a data informada (para localizar um envio sem resposta).
     *
     * @return list<array{reference: string|null, status: string, protocol: string|null, message: string|null, series: int|null, initial_number: int|null, final_number: int|null, environment: string|null}>
     */
    public function searchDisablements(FiscalSetting $setting, DocumentType $type, CarbonImmutable $since): array;

    /** XML homologado da inutilização (`procInutNFe`). */
    public function disablementXml(FiscalSetting $setting, DocumentType $type, string $reference): string;

    public function download(FiscalSetting $setting, FiscalDocument $document, string $format): string;

    public function registerWebhook(string $url): void;

    /**
     * Valida a assinatura e extrai a notificação.
     *
     * @return array{event_id: string, event: string, document: ProviderDocument, integration_id: string|null}|null
     */
    public function parseWebhook(Request $request): ?array;
}
