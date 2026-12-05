<?php

namespace App\Modules\Fiscal\Services;

use App\Modules\Fiscal\Models\FiscalDocument;
use App\Modules\Fiscal\Models\FiscalDocumentCorrection;
use App\Modules\Fiscal\Models\FiscalNumberDisablement;
use App\Modules\Fiscal\Models\FiscalSetting;
use App\Modules\Fiscal\Providers\FiscalProviderException;
use App\Modules\Fiscal\Providers\FiscalProviderRegistry;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * XML e PDF dos documentos fiscais em disco privado (`fiscal`), segregados por empresa: `{empresa}/{tipo}/{ano/mês}/
 * {documento}-{situação}.{formato}`; cartas de correção em `{empresa}/nfe/correcoes/` e inutilizações em
 * `{empresa}/{tipo}/inutilizacoes/`. Cada arquivo guarda o SHA-256 para conferência de integridade. Os arquivos só
 * saem por rota autenticada, com módulo, permissão e empresa conferidos; nunca há URL pública.
 */
class FiscalFiles
{
    public function __construct(private FiscalProviderRegistry $providers) {}

    public function store(FiscalDocument $document): FiscalDocument
    {
        $setting = FiscalSetting::query()->where('company_id', $document->company_id)->firstOrFail();
        $provider = $this->providers->get((string) $document->provider);
        $capabilities = $provider->capabilities();
        $updates = [];

        foreach (['xml' => $capabilities->xml, 'pdf' => $capabilities->pdf] as $format => $supported) {
            if (! $supported) {
                continue;
            }

            $contents = $provider->download($setting, $document, $format);

            if ($format === 'xml' && ! str_contains(substr(ltrim($contents), 0, 200), '<')) {
                throw new FiscalProviderException('O provedor retornou um XML inválido.');
            }

            $path = sprintf('%d/%s/%s/%d-%s.%s', $document->company_id, $document->type->value, ($document->issued_at ?? now())->format('Y/m'), $document->id, $document->status->value, $format);
            $this->disk()->put($path, $contents);
            $updates["{$format}_path"] = $path;
            $updates["{$format}_sha256"] = hash('sha256', $contents);
        }

        $document->update($updates);

        return $document;
    }

    /**
     * Conteúdo conferido pelo SHA-256. Arquivo ausente ou adulterado: nova cópia é obtida do provedor.
     *
     * @return array{contents: string, filename: string, mime: string}
     */
    public function read(FiscalDocument $document, string $format): array
    {
        if (! $document->hasFiles()) {
            throw ValidationException::withMessages(['document' => 'Arquivos disponíveis somente para documentos autorizados ou cancelados.']);
        }

        $path = $document->getAttribute("{$format}_path");
        $hash = $document->getAttribute("{$format}_sha256");
        $contents = is_string($path) && $this->disk()->exists($path) ? (string) $this->disk()->get($path) : null;

        if ($contents === null || ! hash_equals((string) $hash, hash('sha256', $contents))) {
            try {
                $document = $this->store($document);
            } catch (FiscalProviderException $exception) {
                throw ValidationException::withMessages(['document' => $exception->getMessage()]);
            }

            $contents = (string) $this->disk()->get((string) $document->getAttribute("{$format}_path"));
        }

        $name = sprintf('%s-%s-%s.%s', $document->type->value, $document->number ?? "interno-{$document->local_number}", $document->status->value, $format);

        return ['contents' => $contents, 'filename' => $name, 'mime' => $format === 'xml' ? 'application/xml' : 'application/pdf'];
    }

    /** Guarda XML (e PDF, quando houver) da carta de correção registrada. Falha do provedor: nova tentativa depois. */
    public function storeCorrection(FiscalDocumentCorrection $correction): FiscalDocumentCorrection
    {
        $document = FiscalDocument::query()->findOrFail($correction->fiscal_document_id);
        $setting = FiscalSetting::query()->where('company_id', $document->company_id)->firstOrFail();
        $provider = $this->providers->get((string) $document->provider);
        $updates = [];

        foreach (['xml', 'pdf'] as $format) {
            try {
                $contents = $provider->correctionFile($setting, $document, (string) $correction->provider_event_id, $format);
            } catch (FiscalProviderException) {
                continue;
            }

            if ($format === 'xml' && ! str_contains(substr(ltrim($contents), 0, 200), '<')) {
                continue;
            }

            $path = sprintf('%d/nfe/correcoes/%s/%d-%d.%s', $document->company_id, ($correction->registered_at ?? now())->format('Y/m'), $document->id, $correction->id, $format);
            $this->disk()->put($path, $contents);
            $updates["{$format}_path"] = $path;
            $updates["{$format}_sha256"] = hash('sha256', $contents);
        }

        if ($updates !== []) {
            $correction->update($updates);
        }

        return $correction;
    }

    /** Guarda o XML homologado da inutilização (`procInutNFe`). */
    public function storeDisablement(FiscalNumberDisablement $disablement): FiscalNumberDisablement
    {
        $setting = FiscalSetting::query()->where('company_id', $disablement->company_id)->firstOrFail();
        $contents = $this->providers->get($disablement->provider)->disablementXml($setting, $disablement->type, (string) $disablement->provider_reference);

        if (! str_contains(substr(ltrim($contents), 0, 200), '<')) {
            throw new FiscalProviderException('O provedor retornou um XML inválido para a inutilização.');
        }

        $path = sprintf('%d/%s/inutilizacoes/%d/%d.xml', $disablement->company_id, $disablement->type->value, $disablement->year ?? (int) now()->format('Y'), $disablement->id);
        $this->disk()->put($path, $contents);
        $disablement->update(['xml_path' => $path, 'xml_sha256' => hash('sha256', $contents)]);

        return $disablement;
    }

    /**
     * Arquivo de carta de correção ou de inutilização, conferido pelo SHA-256 (ausente ou adulterado: nova cópia).
     *
     * @return array{contents: string, filename: string, mime: string}
     */
    public function readEvidence(FiscalDocumentCorrection|FiscalNumberDisablement $record, string $format): array
    {
        $registered = $record instanceof FiscalDocumentCorrection ? $record->status === FiscalDocumentCorrection::REGISTERED : $record->status === FiscalNumberDisablement::REGISTERED;

        if (! $registered || ($record instanceof FiscalNumberDisablement && $format !== 'xml')) {
            throw ValidationException::withMessages(['document' => 'Arquivo disponível somente para registros homologados.']);
        }

        $read = function () use ($record, $format): ?string {
            $path = $record->getAttribute("{$format}_path");
            $contents = is_string($path) && $this->disk()->exists($path) ? (string) $this->disk()->get($path) : null;

            return $contents !== null && hash_equals((string) $record->getAttribute("{$format}_sha256"), hash('sha256', $contents)) ? $contents : null;
        };
        $contents = $read();

        if ($contents === null) {
            try {
                $record instanceof FiscalDocumentCorrection ? $this->storeCorrection($record) : $this->storeDisablement($record);
            } catch (FiscalProviderException $exception) {
                throw ValidationException::withMessages(['document' => $exception->getMessage()]);
            }

            $contents = $read() ?? throw ValidationException::withMessages(['document' => 'Arquivo ainda não disponível no provedor. Tente novamente em instantes.']);
        }

        $name = $record instanceof FiscalDocumentCorrection
            ? sprintf('cce-%d-%s.%s', $record->fiscal_document_id, $record->sequence ?? $record->id, $format)
            : sprintf('inutilizacao-%s-serie-%d-%d-%d.xml', $record->type->value, $record->series, $record->initial_number, $record->final_number);

        return ['contents' => $contents, 'filename' => $name, 'mime' => $format === 'xml' ? 'application/xml' : 'application/pdf'];
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('fiscal.disk', 'fiscal'));
    }
}
