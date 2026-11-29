<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * VETORFLEX-BI-01: índices para as consultas por período do BI que não tinham índice adequado. Somente índices;
 * nenhuma coluna ou dado é alterado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('party_roles', fn (Blueprint $table) => $table->index(['company_id', 'role', 'created_at'], 'party_roles_bi_created_index'));
        Schema::table('products', fn (Blueprint $table) => $table->index(['company_id', 'created_at'], 'products_bi_created_index'));
        Schema::table('payment_transactions', fn (Blueprint $table) => $table->index(['company_id', 'paid_at'], 'payment_transactions_bi_paid_index'));
        Schema::table('fiscal_documents', fn (Blueprint $table) => $table->index(['company_id', 'status', 'issued_at'], 'fiscal_documents_bi_issued_index'));
    }

    public function down(): void
    {
        Schema::table('fiscal_documents', fn (Blueprint $table) => $table->dropIndex('fiscal_documents_bi_issued_index'));
        Schema::table('payment_transactions', fn (Blueprint $table) => $table->dropIndex('payment_transactions_bi_paid_index'));
        Schema::table('products', fn (Blueprint $table) => $table->dropIndex('products_bi_created_index'));
        Schema::table('party_roles', fn (Blueprint $table) => $table->dropIndex('party_roles_bi_created_index'));
    }
};
