<?php

use App\Models\LeaveRequest;
use App\Models\OfficeTrip;
use App\Models\OvertimeRequest;
use App\Models\User;

test('guests are redirected from approval rekap route', function () {
    $response = $this->get(route('approval.rekap'));

    $response->assertRedirect('/login');
});

test('karyawan role cannot access approval rekap route', function () {
    $karyawan = User::factory()->create(['role' => 'karyawan']);

    $response = $this->actingAs($karyawan)->get(route('approval.rekap'));

    $response->assertStatus(403);
});

test('atasan and admin roles can view rekapitulasi pengajuan page', function () {
    $atasan = User::factory()->create(['role' => 'atasan']);
    $admin = User::factory()->create(['role' => 'admin']);
    $karyawan = User::factory()->create(['role' => 'karyawan', 'atasan_id' => $atasan->id]);

    LeaveRequest::create([
        'user_id' => $karyawan->id,
        'jenis' => 'tidak_masuk',
        'tujuan' => 'Keperluan Keluarga',
        'tanggal_mulai' => now()->toDateString(),
        'keterangan' => 'Ada acara keluarga',
        'status' => 'approved',
    ]);

    OvertimeRequest::create([
        'user_id' => $karyawan->id,
        'tanggal' => now()->toDateString(),
        'jam_mulai' => '17:00:00',
        'jam_selesai' => '20:00:00',
        'lokasi_lembur' => 'Kantor Pusat',
        'alasan' => 'Project Deadline',
        'status' => 'pending',
    ]);

    OfficeTrip::create([
        'user_id' => $karyawan->id,
        'tanggal' => now()->toDateString(),
        'tujuan_alamat' => 'Klien Bandung',
        'jam_keluar' => '08:00:00',
        'jam_kembali' => '17:00:00',
        'alat_transportasi' => 'kendaraan_dinas',
        'alasan' => 'Meeting Klien',
        'status' => 'rejected',
    ]);

    // Atasan access test
    $responseAtasan = $this->actingAs($atasan)->get(route('approval.rekap'));
    $responseAtasan->assertStatus(200);
    $responseAtasan->assertSee('Rekapitulasi Pengajuan Karyawan');
    $responseAtasan->assertSee('Keperluan Keluarga');

    // Admin access test
    $responseAdmin = $this->actingAs($admin)->get(route('approval.rekap'));
    $responseAdmin->assertStatus(200);
    $responseAdmin->assertSee('Rekapitulasi Pengajuan Karyawan');
});

test('atasan and admin can filter rekap by status', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $karyawan = User::factory()->create(['role' => 'karyawan']);

    LeaveRequest::create([
        'user_id' => $karyawan->id,
        'jenis' => 'tidak_masuk',
        'tujuan' => 'Rumah Sakit',
        'tanggal_mulai' => now()->toDateString(),
        'keterangan' => 'Demam tinggi',
        'status' => 'approved',
    ]);

    LeaveRequest::create([
        'user_id' => $karyawan->id,
        'jenis' => 'tidak_masuk',
        'tujuan' => 'Liburan',
        'tanggal_mulai' => now()->toDateString(),
        'keterangan' => 'Cuti tahunan',
        'status' => 'rejected',
    ]);

    $responseFilterApproved = $this->actingAs($admin)->get(route('approval.rekap', ['status' => 'approved']));
    $responseFilterApproved->assertStatus(200);
    $responseFilterApproved->assertSee('Rumah Sakit');
    $responseFilterApproved->assertDontSee('Liburan');
});

test('atasan and admin can filter rekap by date range', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $karyawan = User::factory()->create(['role' => 'karyawan']);

    LeaveRequest::create([
        'user_id' => $karyawan->id,
        'jenis' => 'tidak_masuk',
        'tujuan' => 'Izin Dalam Rentang',
        'tanggal_mulai' => '2026-12-10',
        'keterangan' => 'Keperluan keluarga',
        'status' => 'approved',
    ]);

    LeaveRequest::create([
        'user_id' => $karyawan->id,
        'jenis' => 'tidak_masuk',
        'tujuan' => 'Izin Luar Rentang',
        'tanggal_mulai' => '2026-12-25',
        'keterangan' => 'Libur akhir tahun',
        'status' => 'approved',
    ]);

    OvertimeRequest::create([
        'user_id' => $karyawan->id,
        'tanggal' => '2026-12-12',
        'jam_mulai' => '17:00:00',
        'jam_selesai' => '19:00:00',
        'lokasi_lembur' => 'Lembur Dalam Rentang',
        'alasan' => 'Rilis fitur',
        'status' => 'approved',
    ]);

    OvertimeRequest::create([
        'user_id' => $karyawan->id,
        'tanggal' => '2026-12-01',
        'jam_mulai' => '17:00:00',
        'jam_selesai' => '19:00:00',
        'lokasi_lembur' => 'Lembur Luar Rentang',
        'alasan' => 'Maintenance',
        'status' => 'approved',
    ]);

    OfficeTrip::create([
        'user_id' => $karyawan->id,
        'tanggal' => '2026-12-15',
        'tujuan_alamat' => 'Dinas Dalam Rentang',
        'jam_keluar' => '09:00:00',
        'jam_kembali' => '15:00:00',
        'alat_transportasi' => 'kendaraan_dinas',
        'alasan' => 'Kunjungan klien',
        'status' => 'approved',
    ]);

    OfficeTrip::create([
        'user_id' => $karyawan->id,
        'tanggal' => '2026-11-28',
        'tujuan_alamat' => 'Dinas Luar Rentang',
        'jam_keluar' => '09:00:00',
        'jam_kembali' => '15:00:00',
        'alat_transportasi' => 'kendaraan_dinas',
        'alasan' => 'Survey',
        'status' => 'approved',
    ]);

    $response = $this->actingAs($admin)->get(route('approval.rekap', [
        'tanggal_mulai' => '2026-12-05',
        'tanggal_selesai' => '2026-12-20',
    ]));

    $response->assertStatus(200);
    $response->assertSee('Izin Dalam Rentang');
    $response->assertDontSee('Izin Luar Rentang');
    $response->assertSee('Lembur Dalam Rentang');
    $response->assertDontSee('Lembur Luar Rentang');
    $response->assertSee('Dinas Dalam Rentang');
    $response->assertDontSee('Dinas Luar Rentang');
});
