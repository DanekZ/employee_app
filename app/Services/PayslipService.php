<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\OfficeTrip;
use App\Models\OvertimeRequest;
use App\Models\Payslip;
use App\Models\SalarySetting;
use App\Models\User;
use Carbon\Carbon;

class PayslipService
{
    public function generate(User $user, string $periode): Payslip
    {
        $setting = SalarySetting::firstOrCreate([], [
            'metode_perhitungan' => 'proporsional_173',
            'rate_lembur_per_jam' => 0,
            'rate_dinas_per_jam' => 0,
            'potongan_per_hari_alpha' => 0,
            'potongan_per_hari_izin' => 0,
            'uang_saku_dinas_per_hari' => 0,
            'uang_bensin_per_dinas' => 0,
            'tarif_dinas_non_marketing' => 15000,
            'tarif_dinas_marketing' => 7500,
        ]);

        [$tahun, $bulan] = explode('-', $periode);

        $gajiPokok = (float) ($user->gaji_pokok ?? 0);
        $ratePerJam173 = $gajiPokok / 173;
        $isProporsional = ($setting->metode_perhitungan ?? 'proporsional_173') === 'proporsional_173';

        // 1. Lembur (approved) — menambah gaji berdasarkan jam (desimal)
        $totalJamLembur = round(OvertimeRequest::where('user_id', $user->id)
            ->where('status', 'approved')
            ->whereYear('tanggal', $tahun)
            ->whereMonth('tanggal', $bulan)
            ->get()
            ->sum(function ($item) {
                if ($item->jam_mulai && $item->jam_selesai) {
                    $mulai = Carbon::parse($item->jam_mulai);
                    $selesai = Carbon::parse($item->jam_selesai);
                    if ($selesai->greaterThan($mulai)) {
                        return $mulai->diffInMinutes($selesai) / 60;
                    }
                }

                return 0;
            }), 2);

        $nominalLembur = $isProporsional
            ? round($totalJamLembur * $ratePerJam173, 2)
            : round($totalJamLembur * ($setting->rate_lembur_per_jam ?? 0), 2);

        // 2. Alpha — mengurangi gaji (8 jam/hari pada mode 1/173, atau flat per hari)
        $jumlahHariAlpha = Attendance::where('user_id', $user->id)
            ->where('status', 'alpha')
            ->whereYear('tanggal', $tahun)
            ->whereMonth('tanggal', $bulan)
            ->count();

        $potonganAbsen = $isProporsional
            ? round(($jumlahHariAlpha * 8) * $ratePerJam173, 2)
            : round($jumlahHariAlpha * ($setting->potongan_per_hari_alpha ?? 0), 2);

        // 3. Dinas (approved)
        $officeTrips = OfficeTrip::where('user_id', $user->id)
            ->where('status', 'approved')
            ->whereYear('tanggal', $tahun)
            ->whereMonth('tanggal', $bulan)
            ->get();

        $jumlahHariDinas = $officeTrips->count();

        if ($isProporsional) {
            if (($user->divisi ?? 'non_marketing') === 'marketing') {
                $totalKeperluan = $officeTrips->sum(fn ($item) => max(1, (int) ($item->jumlah_keperluan ?? 1)));
                $nominalDinas = round($totalKeperluan * ($setting->tarif_dinas_marketing ?? 7500), 2);
            } else {
                $nominalDinas = round($jumlahHariDinas * ($setting->tarif_dinas_non_marketing ?? 15000), 2);
            }
        } else {
            $totalJamDinas = $officeTrips->sum(function ($item) {
                if ($item->jam_keluar && $item->jam_kembali) {
                    $keluar = Carbon::parse($item->jam_keluar);
                    $kembali = Carbon::parse($item->jam_kembali);
                    if ($kembali->greaterThan($keluar)) {
                        return $keluar->diffInMinutes($kembali) / 60;
                    }
                }

                return 8; // default 8 jam jika tidak ada jam
            });

            if (($setting->rate_dinas_per_jam ?? 0) > 0) {
                $nominalDinas = round($totalJamDinas * $setting->rate_dinas_per_jam, 2);
            } else {
                $nominalDinas = round($jumlahHariDinas * ($setting->uang_saku_dinas_per_hari ?? 0), 2);
            }
        }

        // Uang Bensin Flat: Hanya untuk dinas kendaraan pribadi dengan peran membawa kendaraan sendiri
        $dinasBawaKendaraan = $officeTrips->filter(function ($item) {
            return $item->alat_transportasi === 'kendaraan_pribadi' && $item->peran_kendaraan === 'bawa_sendiri';
        });

        $jumlahDinasBawaKendaraan = $dinasBawaKendaraan->count();
        $nominalBensin = round($jumlahDinasBawaKendaraan * ($setting->uang_bensin_per_dinas ?? 0), 2);

        // 4. Izin (approved, hanya tidak_masuk & keluar_kantor) — mengurangi gaji
        $izinRequests = LeaveRequest::where('user_id', $user->id)
            ->where('status', 'approved')
            ->whereIn('jenis', ['tidak_masuk', 'keluar_kantor'])
            ->whereYear('tanggal_mulai', $tahun)
            ->whereMonth('tanggal_mulai', $bulan)
            ->get();

        $jumlahHariIzin = $izinRequests->count();
        $totalJamIzin = round($izinRequests->sum(function ($item) {
            if ($item->jenis === 'tidak_masuk') {
                if ($item->tanggal_mulai && $item->tanggal_selesai && $item->tanggal_selesai >= $item->tanggal_mulai) {
                    $days = Carbon::parse($item->tanggal_mulai)->diffInDays(Carbon::parse($item->tanggal_selesai)) + 1;

                    return $days * 8;
                }

                return 8;
            }

            if ($item->jenis === 'keluar_kantor') {
                if ($item->jam_mulai && $item->jam_selesai) {
                    $mulai = Carbon::parse($item->jam_mulai);
                    $selesai = Carbon::parse($item->jam_selesai);
                    if ($selesai->greaterThan($mulai)) {
                        return $mulai->diffInMinutes($selesai) / 60;
                    }
                }
                if ($item->durasi_menit && $item->durasi_menit > 0) {
                    return $item->durasi_menit / 60;
                }
            }

            return 0;
        }), 2);

        $potonganIzin = $isProporsional
            ? round($totalJamIzin * $ratePerJam173, 2)
            : round($jumlahHariIzin * ($setting->potongan_per_hari_izin ?? 0), 2);

        // 5. PPh 21 — default 0
        $pph21 = 0;

        // 6. Total Gaji Bersih
        $totalGajiBersih = $gajiPokok
            + $nominalLembur
            + $nominalDinas
            + $nominalBensin
            - $potonganAbsen
            - $potonganIzin
            - $pph21;

        return Payslip::updateOrCreate(
            ['user_id' => $user->id, 'periode' => $periode],
            [
                'gaji_pokok' => $gajiPokok,
                'total_jam_lembur' => $totalJamLembur,
                'nominal_lembur' => $nominalLembur,
                'jumlah_hari_alpha' => $jumlahHariAlpha,
                'potongan_absen' => $potonganAbsen,
                'jumlah_hari_dinas' => $jumlahHariDinas,
                'jumlah_dinas_bawa_kendaraan' => $jumlahDinasBawaKendaraan,
                'nominal_dinas' => $nominalDinas,
                'nominal_bensin' => $nominalBensin,
                'jumlah_hari_izin' => $jumlahHariIzin,
                'total_jam_izin' => $totalJamIzin,
                'potongan_izin' => $potonganIzin,
                'pph21' => $pph21,
                'total_gaji_bersih' => max(0, $totalGajiBersih),
                'status' => 'draft',
            ]
        );
    }
}
