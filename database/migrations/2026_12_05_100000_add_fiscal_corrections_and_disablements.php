<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * VETORFLEX-FISCAL-01: carta de correção da NF-e (a mais recente substitui as anteriores, como na SEFAZ) e
     * inutilização de numeração da NF-e e da NFC-e. Aditiva; nomes de chave explícitos.
     */
    public function up(): void
    {
        Schema::table('fiscal_documents', function (Blueprint $table) {
            $table->text('correction_letter')->nullable()->after('cancel_reason');
            $table->unsignedTinyInteger('correction_count')->default(0)->after('correction_letter');
            $table->timestamp('corrected_at')->nullable()->after('correction_count');
        });

        Schema::create('fiscal_number_disablements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('type', 10);
            $table->string('environment', 20);
            $table->unsignedSmallInteger('series');
            $table->unsignedInteger('initial_number');
            $table->unsignedInteger('final_number');
            $table->string('reason', 255);
            $table->string('status', 20);
            $table->string('provider', 30);
            $table->string('provider_reference', 60)->nullable();
            $table->string('protocol', 60)->nullable();
            $table->string('message', 1000)->nullable();
            $table->uuid('idempotency_key');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'idempotency_key'], 'fiscal_disablements_idempotency_unique');
            $table->index(['company_id', 'type', 'series'], 'fiscal_disablements_series_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_number_disablements');

        Schema::table('fiscal_documents', function (Blueprint $table) {
            $table->dropColumn(['correction_letter', 'correction_count', 'corrected_at']);
        });
    }
};
