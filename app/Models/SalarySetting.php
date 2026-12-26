<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalarySetting extends Model
{
    protected $fillable = [
        'metode_perhitungan',
        'rate_lembur_per_jam',
        'rate_dinas_per_jam',
        'potongan_per_hari_alpha',
        'potongan_per_hari_izin',
        'uang_saku_dinas_per_hari',
        'uang_bensin_per_dinas',
        'tarif_dinas_non_marketing',
        'tarif_dinas_marketing',
    ];
}
