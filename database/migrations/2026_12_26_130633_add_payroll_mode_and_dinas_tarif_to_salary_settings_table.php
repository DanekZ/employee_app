<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('salary_settings', function (Blueprint $table) {
            $table->string('metode_perhitungan')->default('proporsional_173')->after('id');
            $table->decimal('tarif_dinas_non_marketing', 15, 2)->default(15000)->after('uang_bensin_per_dinas');
            $table->decimal('tarif_dinas_marketing', 15, 2)->default(7500)->after('tarif_dinas_non_marketing');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('salary_settings', function (Blueprint $table) {
            $table->dropColumn([
                'metode_perhitungan',
                'tarif_dinas_non_marketing',
                'tarif_dinas_marketing',
            ]);
        });
    }
};
