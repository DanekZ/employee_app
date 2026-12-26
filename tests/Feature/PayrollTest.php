<?php

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\OfficeTrip;
use App\Models\OvertimeRequest;
use App\Models\Payslip;
use App\Models\SalarySetting;
use App\Models\User;
use App\Services\PayslipService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('atasan can view payroll page', function () {
    $atasan = User::factory()->create(['role' => 'atasan']);

    $response = $this->actingAs($atasan)->get(route('penggajian.index'));

    $response->assertStatus(200);
});

test('karyawan cannot access atasan payroll management page', function () {
    $karyawan = User::factory()->create(['role' => 'karyawan']);

    $response = $this->actingAs($karyawan)->get(route('penggajian.index'));

    $response->assertStatus(403);
});

test('atasan can update global salary settings and employee base salary', function () {
    $atasan = User::factory()->create(['role' => 'atasan']);
    $karyawan = User::factory()->create(['role' => 'karyawan', 'gaji_pokok' => 3000000]);

    // Update settings
    $responseSettings = $this->actingAs($atasan)->post(route('penggajian.update-settings'), [
        'rate_lembur_per_jam' => 25000,
        'rate_dinas_per_jam' => 30000,
        'potongan_per_hari_alpha' => 100000,
        'potongan_per_hari_izin' => 50000,
        'uang_saku_dinas_per_hari' => 0,
        'uang_bensin_per_dinas' => 45000,
    ]);

    $responseSettings->assertRedirect();
    $this->assertDatabaseHas('salary_settings', [
        'rate_lembur_per_jam' => 25000,
        'rate_dinas_per_jam' => 30000,
        'uang_bensin_per_dinas' => 45000,
    ]);

    // Update employee salary
    $responseSalary = $this->actingAs($atasan)->patch(route('penggajian.update-employee-salary', $karyawan->id), [
        'gaji_pokok' => 4500000,
    ]);

    $responseSalary->assertRedirect();
    $this->assertDatabaseHas('users', [
        'id' => $karyawan->id,
        'gaji_pokok' => 4500000,
    ]);
});

test('payslip calculation calculates base salary overtime and dinas correctly in flat manual mode', function () {
    SalarySetting::create([
        'metode_perhitungan' => 'flat_manual',
        'rate_lembur_per_jam' => 20000,
        'rate_dinas_per_jam' => 25000,
        'potongan_per_hari_alpha' => 100000,
        'potongan_per_hari_izin' => 50000,
    ]);

    $employee = User::factory()->create([
        'role' => 'karyawan',
        'gaji_pokok' => 5000000,
    ]);

    // Create approved overtime (3 hours)
    OvertimeRequest::create([
        'user_id' => $employee->id,
        'tanggal' => '2026-09-10',
        'jam_mulai' => '17:00:00',
        'jam_selesai' => '20:00:00',
        'lokasi_lembur' => 'Kantor',
        'alasan' => 'Project launch',
        'status' => 'approved',
    ]);

    // Create approved office trip (4 hours)
    OfficeTrip::create([
        'user_id' => $employee->id,
        'tanggal' => '2026-09-15',
        'jam_keluar' => '08:00:00',
        'jam_kembali' => '12:00:00',
        'tujuan_alamat' => 'Client Site',
        'alasan' => 'Meeting',
        'alat_transportasi' => 'kendaraan_dinas',
        'status' => 'approved',
    ]);

    $service = new PayslipService;
    $payslip = $service->generate($employee, '2026-09');

    expect($payslip->gaji_pokok)->toEqual('5000000.00');
    expect($payslip->total_jam_lembur)->toEqual(3);
    expect($payslip->nominal_lembur)->toEqual('60000.00'); // 3 * 20000
    expect($payslip->nominal_dinas)->toEqual('100000.00'); // 4 * 25000
    expect($payslip->total_gaji_bersih)->toEqual('5160000.00'); // 5000000 + 60000 + 100000
});

test('employee can view published payslips', function () {
    $employee = User::factory()->create(['role' => 'karyawan']);

    // Draft payslip (should not show to employee)
    Payslip::create([
        'user_id' => $employee->id,
        'periode' => '2026-08',
        'gaji_pokok' => 4000000,
        'total_gaji_bersih' => 4000000,
        'status' => 'draft',
    ]);

    // Published payslip (should show)
    Payslip::create([
        'user_id' => $employee->id,
        'periode' => '2026-09',
        'gaji_pokok' => 4000000,
        'total_gaji_bersih' => 4000000,
        'status' => 'terbit',
        'diterbitkan_at' => now(),
    ]);

    $response = $this->actingAs($employee)->get(route('penggajian.my-payslips'));

    $response->assertStatus(200);
});

test('payslip calculation calculates uang bensin flat only for driver bringing personal vehicle', function () {
    SalarySetting::create([
        'metode_perhitungan' => 'flat_manual',
        'rate_lembur_per_jam' => 0,
        'rate_dinas_per_jam' => 20000,
        'potongan_per_hari_alpha' => 0,
        'potongan_per_hari_izin' => 0,
        'uang_bensin_per_dinas' => 50000,
    ]);

    $driver = User::factory()->create([
        'role' => 'karyawan',
        'gaji_pokok' => 4000000,
    ]);

    $passenger = User::factory()->create([
        'role' => 'karyawan',
        'gaji_pokok' => 4000000,
    ]);

    // Trip 1: Driver brings own vehicle (2 hours)
    OfficeTrip::create([
        'user_id' => $driver->id,
        'tanggal' => '2026-09-10',
        'jam_keluar' => '08:00:00',
        'jam_kembali' => '10:00:00',
        'tujuan_alamat' => 'Client Site',
        'alasan' => 'Meeting',
        'alat_transportasi' => 'kendaraan_pribadi',
        'peran_kendaraan' => 'bawa_sendiri',
        'status' => 'approved',
    ]);

    // Trip 2: Passenger rides with driver (2 hours)
    OfficeTrip::create([
        'user_id' => $passenger->id,
        'tanggal' => '2026-09-10',
        'jam_keluar' => '08:00:00',
        'jam_kembali' => '10:00:00',
        'tujuan_alamat' => 'Client Site',
        'alasan' => 'Meeting',
        'alat_transportasi' => 'kendaraan_pribadi',
        'peran_kendaraan' => 'menumpang',
        'menumpang_user_id' => $driver->id,
        'status' => 'approved',
    ]);

    $service = new PayslipService;
    $payslipDriver = $service->generate($driver, '2026-09');
    $payslipPassenger = $service->generate($passenger, '2026-09');

    // Both get benefit dinas (2 hours * 20000 = 40000)
    expect($payslipDriver->nominal_dinas)->toEqual('40000.00');
    expect($payslipPassenger->nominal_dinas)->toEqual('40000.00');

    // Only driver gets uang bensin (1 trip * 50000)
    expect($payslipDriver->jumlah_dinas_bawa_kendaraan)->toEqual(1);
    expect($payslipDriver->nominal_bensin)->toEqual('50000.00');
    expect($payslipDriver->total_gaji_bersih)->toEqual('4090000.00'); // 4000000 + 40000 + 50000

    // Passenger gets Rp 0 bensin
    expect($payslipPassenger->jumlah_dinas_bawa_kendaraan)->toEqual(0);
    expect($payslipPassenger->nominal_bensin)->toEqual('0.00');
    expect($payslipPassenger->total_gaji_bersih)->toEqual('4040000.00'); // 4000000 + 40000
});

test('proporsional 1/173 calculates overtime izin alpha and division-based dinas correctly', function () {
    SalarySetting::create([
        'metode_perhitungan' => 'proporsional_173',
        'uang_bensin_per_dinas' => 25000,
        'tarif_dinas_non_marketing' => 15000,
        'tarif_dinas_marketing' => 7500,
    ]);

    // Gaji pokok 1.730.000 => rate per jam = 10.000
    $nonMarketing = User::factory()->create([
        'role' => 'karyawan',
        'divisi' => 'non_marketing',
        'gaji_pokok' => 1730000,
    ]);

    $marketing = User::factory()->create([
        'role' => 'karyawan',
        'divisi' => 'marketing',
        'gaji_pokok' => 1730000,
    ]);

    // Lembur 1 jam 30 menit (1.5 jam) => 1.5 * 10000 = 15.000
    OvertimeRequest::create([
        'user_id' => $nonMarketing->id,
        'tanggal' => '2026-12-10',
        'jam_mulai' => '17:00:00',
        'jam_selesai' => '18:30:00',
        'lokasi_lembur' => 'Kantor',
        'alasan' => 'Lembur desimal',
        'status' => 'approved',
    ]);

    // Izin tidak_masuk 1 hari (8 jam) => 8 * 10000 = 80.000
    LeaveRequest::create([
        'user_id' => $nonMarketing->id,
        'jenis' => 'tidak_masuk',
        'tujuan' => 'Sakit',
        'tanggal_mulai' => '2026-12-11',
        'keterangan' => 'Demam',
        'status' => 'approved',
    ]);

    // Izin keluar_kantor 1 jam 30 menit (1.5 jam) => 1.5 * 10000 = 15.000
    LeaveRequest::create([
        'user_id' => $nonMarketing->id,
        'jenis' => 'keluar_kantor',
        'tujuan' => 'Bank',
        'tanggal_mulai' => '2026-12-12',
        'jam_mulai' => '10:00:00',
        'jam_selesai' => '11:30:00',
        'keterangan' => 'Urus rekening',
        'status' => 'approved',
    ]);

    // Izin terlambat & pulang_awal TIDAK memotong gaji
    LeaveRequest::create([
        'user_id' => $nonMarketing->id,
        'jenis' => 'terlambat',
        'tujuan' => 'Macet',
        'tanggal_mulai' => '2026-12-13',
        'durasi_menit' => 60,
        'keterangan' => 'Macet jalan',
        'status' => 'approved',
    ]);

    // Alpha 1 hari (8 jam) => 8 * 10000 = 80.000
    Attendance::create([
        'user_id' => $nonMarketing->id,
        'tanggal' => '2026-12-14',
        'status' => 'alpha',
    ]);

    // Dinas non-marketing (bawa kendaraan sendiri) => dinas 15.000 + bensin 25.000
    OfficeTrip::create([
        'user_id' => $nonMarketing->id,
        'tanggal' => '2026-12-15',
        'jam_keluar' => '09:00:00',
        'jam_kembali' => '12:00:00',
        'tujuan_alamat' => 'Klien A',
        'alasan' => 'Kunjungan',
        'alat_transportasi' => 'kendaraan_pribadi',
        'peran_kendaraan' => 'bawa_sendiri',
        'jumlah_keperluan' => 1,
        'status' => 'approved',
    ]);

    // Dinas marketing dengan 3 keperluan (menumpang) => dinas 3 * 7500 = 22.500 + bensin 0
    OfficeTrip::create([
        'user_id' => $marketing->id,
        'tanggal' => '2026-12-15',
        'jam_keluar' => '09:00:00',
        'jam_kembali' => '15:00:00',
        'tujuan_alamat' => 'Klien B, C, D',
        'alasan' => 'Follow up 3 klien',
        'alat_transportasi' => 'kendaraan_pribadi',
        'peran_kendaraan' => 'menumpang',
        'menumpang_user_id' => $nonMarketing->id,
        'jumlah_keperluan' => 3,
        'status' => 'approved',
    ]);

    $service = new PayslipService;
    $slipNonMkt = $service->generate($nonMarketing, '2026-12');
    $slipMkt = $service->generate($marketing, '2026-12');

    expect((float) $slipNonMkt->total_jam_lembur)->toBe(1.5);
    expect($slipNonMkt->nominal_lembur)->toEqual('15000.00');
    expect((float) $slipNonMkt->total_jam_izin)->toBe(9.5);
    expect($slipNonMkt->potongan_izin)->toEqual('95000.00');
    expect($slipNonMkt->potongan_absen)->toEqual('80000.00');
    expect($slipNonMkt->nominal_dinas)->toEqual('15000.00');
    expect($slipNonMkt->nominal_bensin)->toEqual('25000.00');
    // 1.730.000 + 15.000 + 15.000 + 25.000 - 95.000 - 80.000 = 1.610.000
    expect($slipNonMkt->total_gaji_bersih)->toEqual('1610000.00');

    expect($slipMkt->nominal_dinas)->toEqual('22500.00');
    expect($slipMkt->nominal_bensin)->toEqual('0.00');
    expect($slipMkt->total_gaji_bersih)->toEqual('1752500.00');
});

test('atasan can update employee divisi and payroll calculation mode', function () {
    $atasan = User::factory()->create(['role' => 'atasan']);
    $karyawan = User::factory()->create(['role' => 'karyawan', 'divisi' => 'non_marketing', 'gaji_pokok' => 3000000]);

    $this->actingAs($atasan)->patch(route('penggajian.update-employee-salary', $karyawan->id), [
        'gaji_pokok' => 3500000,
        'divisi' => 'marketing',
    ])->assertRedirect();

    $this->assertDatabaseHas('users', [
        'id' => $karyawan->id,
        'gaji_pokok' => 3500000,
        'divisi' => 'marketing',
    ]);

    $this->actingAs($atasan)->post(route('penggajian.update-settings'), [
        'metode_perhitungan' => 'proporsional_173',
        'tarif_dinas_non_marketing' => 15000,
        'tarif_dinas_marketing' => 7500,
        'uang_bensin_per_dinas' => 20000,
    ])->assertRedirect();

    $this->assertDatabaseHas('salary_settings', [
        'metode_perhitungan' => 'proporsional_173',
        'tarif_dinas_non_marketing' => 15000,
        'tarif_dinas_marketing' => 7500,
    ]);
});
