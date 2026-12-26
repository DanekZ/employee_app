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
        Schema::table('payslips', function (Blueprint $table) {
            $table->decimal('total_jam_lembur', 8, 2)->default(0)->change();
            $table->decimal('total_jam_izin', 8, 2)->default(0)->after('jumlah_hari_izin');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            $table->integer('total_jam_lembur')->default(0)->change();
            $table->dropColumn('total_jam_izin');
        });
    }
};
