<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * VETORFLEX-FISCAL-02: preparação da homologação real.
     *
     * - Cartas de correção com histórico próprio (protocolo, evento e XML do provedor). A carta só vale com evidência.
     * - Inutilização escopada por emitente e ano, com conferência no provedor e XML homologado.
     * - Liberação comercial por tipo, bloqueio de emissão, verificação do responsável e tratamento do IBS/CBS.
     * - CST e classificação tributária do IBS/CBS no cadastro fiscal do item.
     *
     * Aditiva; nomes de chave explícitos.
     */
    public function up(): void
    {
        Schema::create('fiscal_document_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('fiscal_document_id')->constrained()->restrictOnDelete();
            $table->text('letter');
            $table->string('status', 20);
            $table->unsignedTinyInteger('sequence')->nullable();
            $table->string('provider_event_id', 60)->nullable();
            $table->string('protocol', 60)->nullable();
            $table->string('code', 20)->nullable();
            $table->string('message', 1000)->nullable();
            $table->string('xml_path')->nullable();
            $table->string('xml_sha256', 64)->nullable();
            $table->string('pdf_path')->nullable();
            $table->string('pdf_sha256', 64)->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'fiscal_document_id'], 'fiscal_corrections_document_index');
            $table->unique(['fiscal_document_id', 'provider_event_id'], 'fiscal_corrections_event_unique');
        });

        Schema::table('fiscal_number_disablements', function (Blueprint $table) {
            $table->string('issuer_document', 14)->nullable()->after('environment');
            $table->unsignedSmallInteger('year')->nullable()->after('issuer_document');
            $table->unsignedTinyInteger('attempts')->default(1)->after('message');
            $table->timestamp('sent_at')->nullable()->after('attempts');
            $table->timestamp('checked_at')->nullable()->after('sent_at');
            $table->string('xml_path')->nullable()->after('checked_at');
            $table->string('xml_sha256', 64)->nullable()->after('xml_path');
        });

        Schema::table('fiscal_settings', function (Blueprint $table) {
            $table->json('ibs_cbs')->nullable()->after('product_defaults');
            $table->json('readiness')->nullable()->after('ibs_cbs');
            $table->json('allowed_types')->nullable()->after('production_released_by');
            $table->json('released_types')->nullable()->after('allowed_types');
            $table->timestamp('issuance_blocked_at')->nullable()->after('released_types');
            $table->string('issuance_block_reason', 255)->nullable()->after('issuance_blocked_at');
            $table->foreignId('responsible_user_id')->nullable()->after('issuance_block_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('identity_verified_at')->nullable()->after('responsible_user_id');
            $table->string('identity_verified_by')->nullable()->after('identity_verified_at');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('ibs_cbs_cst', 3)->nullable()->after('tax_unit');
            $table->string('ibs_cbs_classification', 6)->nullable()->after('ibs_cbs_cst');
        });

        // Liberações anteriores valiam para todos os tipos habilitados: mantidas como estavam.
        DB::table('fiscal_settings')->whereNotNull('production_released_at')->orderBy('id')->each(function (object $setting): void {
            DB::table('fiscal_settings')->where('id', $setting->id)->update(['released_types' => $setting->enabled_types ?? '[]']);
        });

        // Cartas da FISCAL-01 não guardaram evidência do provedor: entram no histórico como "Sem confirmação".
        DB::table('fiscal_documents')->whereNotNull('correction_letter')->orderBy('id')->each(function (object $document): void {
            DB::table('fiscal_document_corrections')->insert([
                'company_id' => $document->company_id, 'fiscal_document_id' => $document->id, 'letter' => $document->correction_letter,
                'status' => 'unconfirmed', 'requested_at' => $document->corrected_at ?? $document->updated_at,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['ibs_cbs_cst', 'ibs_cbs_classification']);
        });

        Schema::table('fiscal_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('responsible_user_id');
            $table->dropColumn(['ibs_cbs', 'readiness', 'allowed_types', 'released_types', 'issuance_blocked_at', 'issuance_block_reason', 'identity_verified_at', 'identity_verified_by']);
        });

        Schema::table('fiscal_number_disablements', function (Blueprint $table) {
            $table->dropColumn(['issuer_document', 'year', 'attempts', 'sent_at', 'checked_at', 'xml_path', 'xml_sha256']);
        });

        Schema::dropIfExists('fiscal_document_corrections');
    }
};
