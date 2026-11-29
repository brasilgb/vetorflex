<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * O cadastro de Clientes aceitava os tipos `shipping` e `other`, que não existem em `AddressType` e quebravam a
 * leitura do endereço. Converte para os equivalentes (`delivery` e `main`); não há perda de dados de endereço.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('party_addresses')->where('type', 'shipping')->update(['type' => 'delivery']);
        DB::table('party_addresses')->where('type', 'other')->update(['type' => 'main']);
    }

    public function down(): void
    {
        // Irreversível de forma segura: os tipos antigos não são lidos pelo sistema.
    }
};
