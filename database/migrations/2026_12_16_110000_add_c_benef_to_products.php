<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Código de benefício fiscal sugerido ao incluir o produto na NF-e/NFC-e. Nulo = não informado: cadastros existentes
     * não são preenchidos. Nos documentos, o código fica em cada item de `fiscal_documents.items` (JSON, `c_benef`).
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('c_benef', 10)->nullable()->after('icms_situation');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('c_benef');
        });
    }
};
