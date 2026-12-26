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
        Schema::table('office_trips', function (Blueprint $table) {
            $table->unsignedInteger('jumlah_keperluan')->default(1)->after('peran_kendaraan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('office_trips', function (Blueprint $table) {
            $table->dropColumn('jumlah_keperluan');
        });
    }
};
