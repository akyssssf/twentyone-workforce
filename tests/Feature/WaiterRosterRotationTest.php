<?php

namespace Tests\Feature;

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Employee;
use App\Models\RosterAssignment;
use App\Models\Shift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WaiterRosterRotationTest extends TestCase
{
    use RefreshDatabase;

    protected Employee $farrel;

    protected Employee $dava;

    protected Employee $nur;

    protected Employee $amal;

    protected Shift $pagi;

    protected Shift $malam;

    protected function setUp(): void
    {
        parent::setUp();

        Branch::firstOrCreate(['code' => 'main'], ['name' => '21 Kafe']);

        $this->pagi = Shift::firstOrCreate(
            ['code' => 'pagi'],
            [
                'name' => 'Shift Pagi',
                'start_time' => '08:00:00',
                'end_time' => '18:00:00',
                'crosses_midnight' => false,
                'break_minutes' => 60,
                'is_break_paid' => true,
                'window_before_hours' => 4,
                'window_after_hours' => 4,
                'is_active' => true,
            ]
        );

        $this->malam = Shift::firstOrCreate(
            ['code' => 'malam'],
            [
                'name' => 'Shift Malam',
                'start_time' => '14:00:00',
                'end_time' => '01:00:00',
                'crosses_midnight' => true,
                'break_minutes' => 60,
                'is_break_paid' => true,
                'window_before_hours' => 4,
                'window_after_hours' => 4,
                'is_active' => true,
            ]
        );

        Division::firstOrCreate(['code' => 'waiter'], ['name' => 'Waiters', 'color' => '#10b981', 'sort_order' => 4]);

        $this->farrel = Employee::factory()->create(['name' => 'Farrel Daffa', 'pin_device' => '3']);
        $this->dava = Employee::factory()->create(['name' => 'Dava Erik Prasetiyo', 'pin_device' => '2']);

        // "Nur" = NURYATI (PIN 19). Bukan Nurdiansyah — dia panggilannya
        // "Dian", PIN 8, dan divisinya Kitchen. Versi pertama tes ini memakai
        // Nurdiansyah, jadi tesnya lulus sambil mengunci pemetaan yang salah.
        $this->nur = Employee::factory()->create(['name' => 'Nuryati', 'pin_device' => '19']);

        $this->amal = Employee::factory()->create(['name' => 'Muhammad Julian Ikhlusul Amal', 'pin_device' => '6']);

        // Orang yang dulu tertukar. Ada di sini supaya tes ikut menjaga dia
        // TIDAK kebagian jadwal waiters.
        Employee::factory()->create(['name' => 'Nurdiansyah', 'pin_device' => '8']);
    }

    public function test_apply_waiters_roster_rotasi_4_minggu(): void
    {
        $this->artisan('roster:apply-waiters --from=2026-08-17 --to=2026-09-30')
            ->assertSuccessful();

        $middle = Shift::where('code', 'middle')->firstOrFail();

        // Minggu 1, Senin 17 Agustus 2026: Waye(Pagi), Dafa(Malam), Nur(Malam), Amal(Off)
        $this->assertShift($this->farrel, '2026-08-17', $this->pagi->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->dava, '2026-08-17', $this->malam->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->nur, '2026-08-17', $this->malam->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->amal, '2026-08-17', null, AssignmentStatus::Off);

        // Minggu 1, Jumat 21 Agustus 2026: Amal(Pagi), Dafa(Middle), Nur(Malam), Waye(Malam)
        $this->assertShift($this->amal, '2026-08-21', $this->pagi->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->dava, '2026-08-21', $middle->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->nur, '2026-08-21', $this->malam->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->farrel, '2026-08-21', $this->malam->id, AssignmentStatus::Scheduled);

        // Minggu 2, Jumat 28 Agustus 2026: Dafa(Pagi), Waye(Middle), Amal(Malam), Nur(Malam)
        $this->assertShift($this->dava, '2026-08-28', $this->pagi->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->farrel, '2026-08-28', $middle->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->amal, '2026-08-28', $this->malam->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->nur, '2026-08-28', $this->malam->id, AssignmentStatus::Scheduled);

        // Minggu 3, Jumat 4 September 2026: Waye(Pagi), Nur(Middle), Dafa(Malam), Amal(Malam)
        $this->assertShift($this->farrel, '2026-09-04', $this->pagi->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->nur, '2026-09-04', $middle->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->dava, '2026-09-04', $this->malam->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->amal, '2026-09-04', $this->malam->id, AssignmentStatus::Scheduled);

        // Minggu 4, Jumat 11 September 2026: Dafa(Pagi), Nur(Middle), Waye(Malam), Amal(Malam)
        $this->assertShift($this->dava, '2026-09-11', $this->pagi->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->nur, '2026-09-11', $middle->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->farrel, '2026-09-11', $this->malam->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->amal, '2026-09-11', $this->malam->id, AssignmentStatus::Scheduled);

        // Perulangan Minggu 1 di 14 September 2026: Waye(Pagi), Dafa(Malam), Nur(Malam), Amal(Off)
        $this->assertShift($this->farrel, '2026-09-14', $this->pagi->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->dava, '2026-09-14', $this->malam->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->nur, '2026-09-14', $this->malam->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->amal, '2026-09-14', null, AssignmentStatus::Off);
    }

    public function test_rotasi_sabtu_baru_berlaku_per_desember_2026(): void
    {
        $this->artisan('roster:apply-waiters --from=2026-11-28 --to=2027-01-02')->assertSuccessful();

        $middle = Shift::where('code', 'middle')->firstOrFail();

        // [tanggal => pagi, middle, malam, malam]
        $harapan = [
            '2026-12-05' => ['amal', 'nur', 'farrel', 'dava'],
            '2026-12-12' => ['nur', 'farrel', 'dava', 'amal'],
            '2026-12-19' => ['farrel', 'dava', 'amal', 'nur'],
            '2026-12-26' => ['dava', 'amal', 'nur', 'farrel'],
            '2027-01-02' => ['amal', 'nur', 'farrel', 'dava'],
        ];

        foreach ($harapan as $tanggal => [$pagi, $tengah, $malamA, $malamB]) {
            $this->assertShift($this->{$pagi}, $tanggal, $this->pagi->id, AssignmentStatus::Scheduled);
            $this->assertShift($this->{$tengah}, $tanggal, $middle->id, AssignmentStatus::Scheduled);
            $this->assertShift($this->{$malamA}, $tanggal, $this->malam->id, AssignmentStatus::Scheduled);
            $this->assertShift($this->{$malamB}, $tanggal, $this->malam->id, AssignmentStatus::Scheduled);
        }

        // Sabtu sebelum Desember tetap pola lama: Waye pagi, Nur middle.
        $this->assertShift($this->farrel, '2026-11-28', $this->pagi->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->nur, '2026-11-28', $middle->id, AssignmentStatus::Scheduled);
    }

    /**
     * Hari Minggu TIDAK punya shift middle — dua orang di shift 1, dua di
     * shift 2. Kelihatan seperti salah ketik dibanding Jumat/Sabtu yang
     * selalu punya middle, padahal memang begitu jadwalnya. Dikunci di sini
     * supaya tidak "diperbaiki" jadi salah oleh yang membaca berikutnya.
     */
    public function test_hari_minggu_tanpa_middle_dua_orang_shift_pagi(): void
    {
        $this->artisan('roster:apply-waiters --from=2026-08-17 --to=2026-09-30')
            ->assertSuccessful();

        $middle = Shift::where('code', 'middle')->firstOrFail();

        // Minggu 23 Agustus: 1 = Amal + Waye, 2 = Nur + Dafa.
        $this->assertShift($this->amal, '2026-08-23', $this->pagi->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->farrel, '2026-08-23', $this->pagi->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->nur, '2026-08-23', $this->malam->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->dava, '2026-08-23', $this->malam->id, AssignmentStatus::Scheduled);

        $this->assertSame(0, RosterAssignment::whereDate('work_date', Carbon::parse('2026-08-23'))
            ->where('shift_id', $middle->id)->count());
    }

    /**
     * Kamis MINGGU 1 sendirian polanya: "1 = Waye", sementara Kamis minggu
     * 2-4 "1 = Amal". Senin-Rabu memang sama tiap minggu, jadi Kamis yang
     * beda ini gampang disangka kekeliruan — padahal sesuai jadwal.
     */
    public function test_kamis_minggu_pertama_beda_dari_kamis_minggu_lain(): void
    {
        $this->artisan('roster:apply-waiters --from=2026-08-17 --to=2026-09-30')
            ->assertSuccessful();

        // Kamis 20 Agustus (Minggu 1): Waye pagi, Nur libur.
        $this->assertShift($this->farrel, '2026-08-20', $this->pagi->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->amal, '2026-08-20', $this->malam->id, AssignmentStatus::Scheduled);

        // Kamis 27 Agustus (Minggu 2): giliran Amal yang pagi.
        $this->assertShift($this->amal, '2026-08-27', $this->pagi->id, AssignmentStatus::Scheduled);
        $this->assertShift($this->farrel, '2026-08-27', $this->malam->id, AssignmentStatus::Scheduled);
    }

    /**
     * Nurdiansyah divisi Kitchen dan panggilannya "Dian" — bukan "Nur".
     * Pernah tertukar sekali dan bikin dia kebagian rotasi waiters selama
     * enam minggu sementara Nuryati hilang dari jadwal.
     */
    public function test_nurdiansyah_tidak_ikut_rotasi_waiters(): void
    {
        $dian = Employee::where('pin_device', '8')->sole();

        $this->artisan('roster:apply-waiters --from=2026-08-17 --to=2026-09-30')
            ->assertSuccessful();

        $this->assertSame(0, RosterAssignment::where('employee_id', $dian->id)->count());
    }

    /** Pemetaan PIN yang tidak cocok dengan namanya harus berhenti, bukan diam-diam jalan. */
    public function test_pemetaan_pin_yang_salah_ditolak(): void
    {
        Employee::where('pin_device', '19')->sole()->update(['pin_device' => '99']);

        $this->artisan('roster:apply-waiters --from=2026-08-17 --to=2026-08-18')
            ->assertFailed();
    }

    protected function assertShift(Employee $emp, string $date, ?int $shiftId, AssignmentStatus $status): void
    {
        $assignment = RosterAssignment::where('employee_id', $emp->id)
            ->whereDate('work_date', Carbon::parse($date))
            ->first();

        $this->assertNotNull($assignment, "Assignment untuk {$emp->name} pada {$date} tidak ditemukan.");
        $this->assertSame($shiftId, $assignment->shift_id);
        $this->assertSame($status, $assignment->status);
    }

    /**
     * Regresi: rotasi ini dulu memakai updateOrCreate untuk Shift Middle, jadi
     * setiap kali dijalankan jam master Middle dikembalikan ke 11:30 dan jamnya
     * disembunyikan lagi — menimpa perubahan yang sudah dilakukan lewat
     * shift:edit, tanpa pesan apa pun. Jam Middle diubah jadi 12:00 dengan
     * sengaja, dan rotasi tidak berhak mengembalikannya.
     */
    public function test_rotasi_tidak_menulis_ulang_jam_master_middle(): void
    {
        Shift::firstOrCreate(['code' => 'middle'], [
            'name' => 'Shift Middle', 'start_time' => '11:30:00', 'end_time' => '01:00:00',
            'crosses_midnight' => true, 'break_minutes' => 60, 'is_break_paid' => true,
            'window_before_hours' => 4, 'window_after_hours' => 4, 'is_active' => true,
        ]);

        Shift::where('code', 'middle')->update(['start_time' => '12:00:00', 'show_hours' => true]);

        $this->artisan('roster:apply-waiters --from=2026-08-17 --to=2026-08-23')->assertSuccessful();

        $middle = Shift::where('code', 'middle')->firstOrFail();

        $this->assertSame('12:00:00', $middle->start_time);
        $this->assertTrue((bool) $middle->show_hours);
    }
}
