<?php

namespace App\Services\Tugas;

use App\Enums\AssignmentStatus;
use App\Models\RosterAssignment;
use App\Models\TaskReport;
use App\Models\TaskReportPhoto;
use App\Models\User;
use App\Support\OperationalDate;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Status harian tugas shift manajer.
 *
 * Urutan penentuan status satu hari:
 *  1. semua tugas wajib terisi        → Lengkap
 *  2. jadwalnya libur                 → Libur (tidak dihitung bolong)
 *  3. hari operasional yang berjalan  → Berjalan
 *  4. tidak ada isian sama sekali     → Kosong
 *  5. sisanya                         → Kurang
 */
class TugasShiftService
{
    /** Karyawan yang ditunjuk mengisi; null kalau belum ditunjuk. */
    public static function pengisiId(): ?int
    {
        return Settings::int('tugas.employee_id') ?: null;
    }

    public static function bolehMengisi(?User $user): bool
    {
        return $user?->employee_id !== null
            && (int) $user->employee_id === self::pengisiId();
    }

    public function hariIni(): string
    {
        return OperationalDate::today()->toDateString();
    }

    /**
     * Isian satu hari, berkunci kode tugas.
     *
     * @return Collection<string, TaskReport>
     */
    public function isian(int $employeeId, string $tanggal): Collection
    {
        return TaskReport::query()
            ->with('photos')
            ->where('employee_id', $employeeId)
            ->where('work_date', $tanggal)
            ->get()
            ->keyBy('task_code');
    }

    /** Isian terakhir sebuah tugas SEBELUM tanggal ini. */
    public function sebelumnya(int $employeeId, string $kode, string $tanggal): ?TaskReport
    {
        return TaskReport::query()
            ->where('employee_id', $employeeId)
            ->where('task_code', $kode)
            ->where('work_date', '<', $tanggal)
            ->orderByDesc('work_date')
            ->first();
    }

    /**
     * Daftar belanja dari stock opname terakhir. Bukan "kemarin" persis:
     * setelah libur, daftar yang berlaku adalah opname terakhir yang diisi.
     *
     * @return array{tanggal: ?string, barang: list<string>}
     */
    public function daftarBelanja(int $employeeId, string $tanggal): array
    {
        $opname = $this->sebelumnya($employeeId, 'opname', $tanggal);

        return [
            'tanggal' => $opname?->work_date,
            'barang' => $opname?->data['belanja'] ?? [],
        ];
    }

    public function libur(int $employeeId, string $tanggal): bool
    {
        $jadwal = RosterAssignment::query()
            ->where('employee_id', $employeeId)
            ->whereDate('work_date', $tanggal)
            ->where('status', '!=', AssignmentStatus::Cancelled->value)
            ->get();

        // Tanpa baris roster = belum dijadwalkan, bukan libur.
        return $jadwal->isNotEmpty()
            && $jadwal->every(fn (RosterAssignment $a) => ! $a->status->isWorking());
    }

    /** @param Collection<string, TaskReport> $isian */
    public function status(Collection $isian, bool $libur, bool $berjalan): string
    {
        $wajib = DaftarTugas::kodeWajib();

        if ($isian->keys()->intersect($wajib)->count() === count($wajib)) {
            return 'lengkap';
        }

        return match (true) {
            $libur => 'libur',
            $berjalan => 'berjalan',
            $isian->isEmpty() => 'kosong',
            default => 'kurang',
        };
    }

    /** @return array{terisi: int, wajib: int, libur: bool} */
    public function ringkasanHariIni(int $employeeId): array
    {
        $tanggal = $this->hariIni();
        $wajib = DaftarTugas::kodeWajib();

        return [
            'terisi' => $this->isian($employeeId, $tanggal)->keys()->intersect($wajib)->count(),
            'wajib' => count($wajib),
            'libur' => $this->libur($employeeId, $tanggal),
        ];
    }

    /**
     * Rekap satu bulan, terbaru di atas. Tanggal sebelum fitur dipakai dan
     * tanggal yang belum tiba tidak ditampilkan, supaya tidak terbaca bolong.
     *
     * @return array{hari: list<array<string, mixed>>, jumlah: array<string, int>}
     */
    public function rekap(int $employeeId, string $periode): array
    {
        $hariIni = $this->hariIni();
        $awal = Carbon::createFromFormat('Y-m-d', $periode.'-01')->startOfDay();
        $mulai = Settings::string('tugas.mulai') ?: $hariIni;

        $dari = max($awal->toDateString(), $mulai);
        $sampai = min($awal->copy()->endOfMonth()->toDateString(), $hariIni);

        $semua = TaskReport::query()
            ->with('photos')
            ->where('employee_id', $employeeId)
            ->whereBetween('work_date', [$awal->toDateString(), $sampai])
            ->get()
            ->groupBy('work_date');

        $hari = [];
        $jumlah = ['lengkap' => 0, 'kurang' => 0, 'kosong' => 0, 'libur' => 0, 'berjalan' => 0];

        // Isian yang sudah ada tetap tampil walau tanggal mulai digeser maju.
        $pertama = min($dari, $semua->keys()->min() ?? $dari);

        for ($t = Carbon::parse($sampai); $t->toDateString() >= $pertama; $t->subDay()) {
            $tanggal = $t->toDateString();
            $isian = ($semua->get($tanggal) ?? collect())->keyBy('task_code');

            if ($tanggal < $mulai && $isian->isEmpty()) {
                continue;
            }

            $status = $this->status($isian, $this->libur($employeeId, $tanggal), $tanggal === $hariIni);
            $jumlah[$status]++;

            $hari[] = [
                'tanggal' => $tanggal,
                'status' => $status,
                'isian' => $isian,
                'omset' => $this->perubahanOmset($employeeId, $isian->get('omset')),
            ];
        }

        return ['hari' => $hari, 'jumlah' => $jumlah];
    }

    /**
     * Naik atau turun dibanding isian omset sebelumnya.
     *
     * @return array{nilai: int, selisih: ?int, pembanding: ?string}|null
     */
    public function perubahanOmset(int $employeeId, ?TaskReport $omset): ?array
    {
        if ($omset === null) {
            return null;
        }

        $lalu = $this->sebelumnya($employeeId, 'omset', $omset->work_date);
        $nilai = (int) ($omset->data['omset'] ?? 0);

        return [
            'nilai' => $nilai,
            'selisih' => $lalu !== null ? $nilai - (int) ($lalu->data['omset'] ?? 0) : null,
            'pembanding' => $lalu?->work_date,
        ];
    }

    /**
     * Foto yang berkasnya sudah pernah diunggah di isian lain.
     *
     * @param  Collection<int, TaskReportPhoto>  $foto
     * @return array<int, string> id foto => keterangan pemakaian pertamanya
     */
    public function fotoUlang(Collection $foto): array
    {
        if ($foto->isEmpty()) {
            return [];
        }

        $asal = TaskReportPhoto::query()
            ->with('report')
            ->whereIn('hash', $foto->pluck('hash')->unique())
            ->orderBy('id')
            ->get()
            ->groupBy('hash')
            ->map->first();

        $hasil = [];

        foreach ($foto as $f) {
            $pertama = $asal->get($f->hash);

            if ($pertama === null || $pertama->id === $f->id) {
                continue;
            }

            $hasil[$f->id] = DaftarTugas::nama($pertama->report->task_code).' '
                .Carbon::parse($pertama->report->work_date)->translatedFormat('d M');
        }

        return $hasil;
    }
}
