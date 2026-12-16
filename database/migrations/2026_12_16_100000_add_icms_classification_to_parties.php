<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Valores sugeridos para a NF-e. Nulo = não classificado: cadastros existentes não são alterados nem presumidos. */
    public function up(): void
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->unsignedTinyInteger('icms_taxpayer_indicator')->nullable()->after('state_registration');
            $table->boolean('final_consumer')->nullable()->after('icms_taxpayer_indicator');
        });
    }

    public function down(): void
    {
        Schema::table('parties', function (Blueprint $table) {
            $table->dropColumn(['icms_taxpayer_indicator', 'final_consumer']);
        });
    }
};
