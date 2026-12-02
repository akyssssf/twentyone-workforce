<?php

namespace Tests\Feature;

use App\Enums\AssignmentStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\RosterAssignment;
use App\Models\TaskReport;
use App\Models\TaskReportPhoto;
use App\Models\User;
use App\Services\Roster\RosterService;
use App\Services\Tugas\TugasShiftService;
use App\Support\Settings;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TugasShiftTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $pengisi;

    protected User $lain;

    protected Employee $manajer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        Storage::fake('local');
        $this->jam('2026-11-26 09:00');

        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->manajer = Employee::factory()->create(['branch_id' => Branch::current()->id, 'name' => 'Manajer Uji']);
        $this->pengisi = $this->akun($this->manajer);
        $this->lain = $this->akun(Employee::factory()->create(['branch_id' => Branch::current()->id]));

        Settings::put('tugas.employee_id', $this->manajer->id);
        Settings::put('tugas.mulai', '2026-11-24');
    }

    protected function akun(Employee $e): User
    {
        return User::factory()->create(['role' => UserRole::Karyawan, 'employee_id' => $e->id, 'is_active' => true]);
    }

    protected function jam(string $waktu): void
    {
        Carbon::setTestNow(Carbon::parse($waktu, config('attendance.timezone')));
    }

    protected function simpan(string $tugas, array $isi, string $tanggal = '2026-11-26')
    {
        return $this->actingAs($this->pengisi)->post("/tugas-shift/{$tugas}", ['tanggal' => $tanggal] + $isi);
    }

    protected function foto(int $lebar = 40): UploadedFile
    {
        return UploadedFile::fake()->image('bukti.jpg', $lebar, 30);
    }

    protected function isiSemua(string $tanggal = '2026-11-26'): void
    {
        $this->simpan('belanja', ['foto' => [$this->foto(41)]], $tanggal);
        $this->simpan('briefing', ['catatan' => 'Poin'], $tanggal);
        $this->simpan('opname', ['foto' => [$this->foto(43)], 'tautan' => 'https://docs.google.com/spreadsheets/d/abc'], $tanggal);
        $this->simpan('evaluasi', ['catatan' => 'Lancar'], $tanggal);
        $this->simpan('omset', ['omset' => '2500000', 'sebab' => 'Ramai', 'tindakan' => 'Tambah stok'], $tanggal);
    }

    public function test_hanya_yang_ditunjuk_bisa_membuka_dan_mengisi(): void
    {
        $this->actingAs($this->pengisi)->get('/tugas-shift')->assertOk()->assertSee('Stock opname');
        $this->actingAs($this->lain)->get('/tugas-shift')->assertForbidden();
        $this->actingAs($this->lain)->post('/tugas-shift/briefing', ['tanggal' => '2026-11-26', 'catatan' => 'x'])->assertForbidden();
        $this->assertSame(0, TaskReport::count());
    }

    public function test_menu_dan_ringkasan_beranda_hanya_untuk_pengisi(): void
    {
        $this->actingAs($this->pengisi)->get('/karyawan')->assertSee('Tugas shift hari ini')->assertSee('0 dari 5');
        $this->actingAs($this->lain)->get('/karyawan')->assertDontSee('Tugas shift hari ini')->assertDontSee('/tugas-shift');
    }

    public function test_akun_admin_yang_ditunjuk_juga_bisa_mengisi(): void
    {
        $this->pengisi->update(['role' => UserRole::Admin]);

        $this->actingAs($this->pengisi->fresh())->get('/tugas-shift')->assertOk();
        $this->get('/manajer/tugas')->assertOk()->assertSee('Isi Tugas Shift');
    }

    public function test_foto_wajib_untuk_belanja_dan_disimpan_privat(): void
    {
        $this->simpan('belanja', [])->assertSessionHasErrors('foto');
        $this->assertSame(0, TaskReport::count());

        $this->simpan('belanja', ['foto' => [$this->foto()]])->assertSessionHasNoErrors();

        $foto = TaskReportPhoto::sole();
        Storage::disk('local')->assertExists($foto->path);
        $this->assertStringStartsWith('tugas/2026-11/', $foto->path);

        // Mengubah catatan sesudahnya tidak meminta foto lagi.
        $this->simpan('belanja', ['catatan' => 'sirup'])->assertSessionHasNoErrors();
        $this->assertSame('sirup', TaskReport::sole()->note);
        $this->assertSame(1, TaskReportPhoto::count());
    }

    public function test_foto_bisa_dipilih_dari_galeri_di_semua_tugas(): void
    {
        $halaman = $this->actingAs($this->pengisi)->get('/tugas-shift')->assertOk()->getContent();

        // Tanpa capture, ponsel menawarkan galeri selain kamera.
        $this->assertStringNotContainsString('capture=', $halaman);
        $this->assertSame(6, substr_count($halaman, 'name="foto[]"'));
        $this->assertSame(6, substr_count($halaman, ' multiple'));
    }

    public function test_foto_besar_dikecilkan_di_server(): void
    {
        $this->simpan('belanja', ['foto' => [UploadedFile::fake()->image('besar.jpg', 3200, 2400)]]);

        [$lebar, $tinggi] = getimagesizefromstring(Storage::disk('local')->get(TaskReportPhoto::sole()->path));

        $this->assertSame([1600, 1200], [$lebar, $tinggi]);
    }

    public function test_foto_hanya_untuk_admin_dan_pemiliknya(): void
    {
        $this->simpan('belanja', ['foto' => [$this->foto()]]);
        $url = '/tugas-shift/foto/'.TaskReportPhoto::sole()->id;

        $this->actingAs($this->pengisi)->get($url)->assertOk();
        $this->actingAs($this->admin)->get($url)->assertOk();
        $this->actingAs($this->lain)->get($url)->assertForbidden();

        auth()->logout();
        $this->get($url)->assertRedirect('/masuk');
    }

    public function test_tanggal_lama_ditolak_dan_lewat_tengah_malam_masih_hari_yang_sama(): void
    {
        $this->simpan('briefing', ['catatan' => 'x'], '2026-11-25')->assertSessionHasErrors('tanggal');
        $this->assertSame(0, TaskReport::count());

        $this->jam('2026-11-27 00:40');
        $this->simpan('briefing', ['catatan' => 'tutup'], '2026-11-26')->assertSessionHasNoErrors();
        $this->assertSame('2026-11-26', TaskReport::sole()->work_date);
    }

    public function test_daftar_belanja_malam_muncul_besok_pagi_dan_disalin(): void
    {
        $this->simpan('opname', [
            'foto' => [$this->foto()],
            'belanja_besok' => "Susu 2 karton\r\n\r\n- Es batu\nCup 16oz",
        ]);

        $this->jam('2026-11-27 08:30');
        $this->actingAs($this->pengisi)->get('/tugas-shift')->assertSee('Susu 2 karton')->assertSee('Es batu');

        $this->simpan('belanja', ['dibeli' => ['Susu 2 karton', 'Karangan'], 'foto' => [$this->foto()]], '2026-11-27');

        $data = TaskReport::where('task_code', 'belanja')->sole()->data;
        $this->assertSame(['Susu 2 karton', 'Es batu', 'Cup 16oz'], $data['daftar']);
        $this->assertSame(['Susu 2 karton'], $data['dibeli']);
    }

    public function test_opname_wajib_foto_dan_tautan_boleh_kosong(): void
    {
        $this->simpan('opname', ['tautan' => 'https://docs.google.com/spreadsheets/d/abc'])->assertSessionHasErrors('foto');
        $this->assertSame(0, TaskReport::count());

        $this->simpan('opname', ['foto' => [$this->foto(41), $this->foto(42)]])->assertSessionHasNoErrors();
        $this->assertSame('', Settings::string('tugas.tautan_opname'));
        $this->assertSame(2, TaskReportPhoto::count());

        // Lembar berikutnya ditambahkan sesudahnya tanpa mengisi ulang apa pun.
        $this->simpan('opname', ['foto' => [$this->foto(44)]])->assertSessionHasNoErrors();
        $this->assertSame(3, TaskReportPhoto::count());

        $this->actingAs($this->admin)->get('/manajer/tugas')
            ->assertOk()
            ->assertSee('Sudah stock opname')
            ->assertDontSee('Buka spreadsheet');
    }

    public function test_foto_opname_dibatasi_enam_dan_yang_kembar_dilewati(): void
    {
        $tujuh = array_map(fn (int $lebar) => $this->foto($lebar), range(41, 47));
        $this->simpan('opname', ['foto' => $tujuh])->assertSessionHasErrors('foto');
        $this->assertSame(0, TaskReportPhoto::count());

        $lembar = $this->foto(40);
        $salinan = UploadedFile::fake()->createWithContent('lain.jpg', file_get_contents($lembar->getRealPath()));
        $this->simpan('opname', ['foto' => [$lembar, $salinan]])->assertSessionHasNoErrors();
        $this->assertSame(1, TaskReportPhoto::count());

        // Enam lagi di atas satu yang sudah ada: hanya lima yang muat.
        $this->simpan('opname', ['foto' => array_slice($tujuh, 0, 6)])->assertSessionHasNoErrors();
        $this->assertSame(6, TaskReportPhoto::count());
    }

    public function test_berkas_bukan_foto_ditolak_pada_unggahan_banyak(): void
    {
        $this->simpan('opname', ['foto' => [$this->foto(), UploadedFile::fake()->create('nota.pdf', 10, 'application/pdf')]])
            ->assertSessionHasErrors('foto.1');
        $this->assertSame(0, TaskReport::count());
    }

    public function test_tautan_opname_diisi_sekali_lalu_diubah_lewat_pensil(): void
    {
        $url = 'https://docs.google.com/spreadsheets/d/abc';

        $this->actingAs($this->pengisi)->get('/tugas-shift')->assertSee('Belum ada tautan')->assertDontSee('Ubah tautan');
        $this->simpan('opname', ['foto' => [$this->foto()], 'tautan' => $url]);

        // Besoknya langsung tampil, dengan tombol pensil.
        $this->jam('2026-11-27 22:00');
        $this->actingAs($this->pengisi)->get('/tugas-shift')->assertSee('Buka spreadsheet')->assertSee('Ubah tautan')->assertSee($url);
        $this->actingAs($this->admin)->get('/manajer/tugas')->assertSee('Buka spreadsheet stok');

        // Tidak mengirim kolomnya tidak menghapus; mengosongkannya menghapus.
        $this->simpan('opname', ['foto' => [$this->foto(41)]], '2026-11-27');
        $this->assertSame($url, Settings::string('tugas.tautan_opname'));
        $this->simpan('opname', ['tautan' => ''], '2026-11-27')->assertSessionHasNoErrors();
        $this->assertSame('', Settings::string('tugas.tautan_opname'));
    }

    public function test_tautan_opname_harus_google_docs(): void
    {
        $this->simpan('opname', ['tautan' => 'https://contoh.test/x'])->assertSessionHasErrors('tautan');
        $this->simpan('opname', ['tautan' => 'javascript:alert(1)'])->assertSessionHasErrors('tautan');
        $this->assertSame('', Settings::string('tugas.tautan_opname'));
    }

    public function test_omset_menerima_format_rupiah_dan_menolak_singkatan(): void
    {
        $isi = ['sebab' => 'a', 'tindakan' => 'b'];

        $this->simpan('omset', ['omset' => '2,5 juta'] + $isi)->assertSessionHasErrors('omset');
        $this->simpan('omset', ['omset' => 'Rp 2.500.000'] + $isi)->assertSessionHasNoErrors();

        $this->assertSame(2500000, TaskReport::sole()->data['omset']);
    }

    public function test_omset_dibandingkan_dengan_isian_sebelumnya(): void
    {
        $this->simpan('omset', ['omset' => '3000000', 'sebab' => 'a', 'tindakan' => 'b']);
        $this->jam('2026-11-28 22:00');
        $this->simpan('omset', ['omset' => '2400000', 'sebab' => 'a', 'tindakan' => 'b'], '2026-11-28');

        $r = TaskReport::where('work_date', '2026-11-28')->sole();
        $hasil = app(TugasShiftService::class)->perubahanOmset($this->manajer->id, $r);

        $this->assertSame(-600000, $hasil['selisih']);
        $this->assertSame('2026-11-26', $hasil['pembanding']);
    }

    public function test_status_harian_di_rekap(): void
    {
        $this->jam('2026-11-24 09:00');
        $this->isiSemua('2026-11-24');
        $this->jam('2026-11-25 09:00');
        $this->simpan('briefing', ['catatan' => 'x'], '2026-11-25');
        $this->jam('2026-11-27 09:00');

        $rekap = app(TugasShiftService::class)->rekap($this->manajer->id, '2026-11');
        $status = collect($rekap['hari'])->pluck('status', 'tanggal')->all();

        $this->assertSame([
            '2026-11-27' => 'berjalan',
            '2026-11-26' => 'kosong',
            '2026-11-25' => 'kurang',
            '2026-11-24' => 'lengkap',
        ], $status);
    }

    public function test_gramasi_hanya_diisi_kalau_ada_perubahan(): void
    {
        $this->simpan('gramasi', [])->assertSessionHasErrors('catatan');
        $this->simpan('gramasi', ['catatan' => 'Matcha latte: powder 15 gr jadi 18 gr'])->assertSessionHasNoErrors();

        $this->assertSame(0, TaskReportPhoto::count());
    }

    public function test_tugas_opsional_tidak_membuat_hari_kurang(): void
    {
        $this->isiSemua();

        $this->assertSame('lengkap', app(TugasShiftService::class)->rekap($this->manajer->id, '2026-11')['hari'][0]['status']);
        $this->assertSame(0, TaskReport::whereIn('task_code', ['menu', 'gramasi'])->count());
    }

    public function test_hari_libur_menurut_roster_tidak_dihitung_kosong(): void
    {
        $roster = app(RosterService::class)->findOrCreate(2026, 11);
        RosterAssignment::create([
            'roster_id' => $roster->id,
            'employee_id' => $this->manajer->id,
            'work_date' => '2026-11-25',
            'shift_id' => null,
            'status' => AssignmentStatus::Off,
            'source' => 'manual',
        ]);

        $status = collect(app(TugasShiftService::class)->rekap($this->manajer->id, '2026-11')['hari'])
            ->pluck('status', 'tanggal');

        $this->assertSame('libur', $status['2026-11-25']);
        $this->assertSame('kosong', $status['2026-11-24']);
    }

    public function test_foto_yang_dipakai_ulang_ditandai_di_rekap(): void
    {
        $foto = $this->foto();
        $salinan = UploadedFile::fake()->createWithContent('lain.jpg', file_get_contents($foto->getRealPath()));

        $this->jam('2026-11-25 09:00');
        $this->simpan('belanja', ['foto' => [$foto]], '2026-11-25');
        $this->jam('2026-11-26 09:00');
        $this->simpan('belanja', ['foto' => [$salinan]]);

        $this->actingAs($this->admin)->get('/manajer/tugas')
            ->assertOk()
            ->assertSee('Foto dipakai ulang')
            ->assertSee('Foto sama dengan Belanja bahan 25 Nov');
    }

    public function test_rekap_menampilkan_isian_dan_hanya_untuk_admin(): void
    {
        $this->isiSemua();

        $this->actingAs($this->admin)->get('/manajer/tugas')
            ->assertOk()
            ->assertSee('Manajer Uji')
            ->assertSee('Sudah stock opname')
            ->assertSee('Rp 2.500.000')
            ->assertSee('Tambah stok');

        $this->actingAs($this->lain)->get('/manajer/tugas')->assertRedirect('/karyawan');
    }

    public function test_admin_menunjuk_pengisi(): void
    {
        $this->actingAs($this->admin)
            ->post('/manajer/tugas/atur', ['employee_id' => $this->lain->employee_id, 'mulai' => ''])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->lain)->get('/tugas-shift')->assertOk();
        $this->actingAs($this->pengisi)->get('/tugas-shift')->assertForbidden();
        $this->assertSame('2026-11-26', Settings::string('tugas.mulai'));
    }

    public function test_belum_ada_pengisi(): void
    {
        Settings::put('tugas.employee_id', 0);

        $this->actingAs($this->pengisi)->get('/tugas-shift')->assertForbidden();
        $this->actingAs($this->admin)->get('/manajer/tugas')->assertOk()->assertSee('Pilih dulu siapa yang mengisi');
    }
}
