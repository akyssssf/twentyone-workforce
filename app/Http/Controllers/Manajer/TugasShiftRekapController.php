<?php

namespace App\Http\Controllers\Manajer;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\Audit\AuditLogger;
use App\Services\Tugas\TugasShiftService;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Rekap tugas shift untuk pemilik: tanggal mana lengkap, kurang, atau kosong.
 */
class TugasShiftRekapController extends Controller
{
    public function index(Request $request, TugasShiftService $service)
    {
        $periode = (string) $request->query('bulan');

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
            $periode = substr($service->hariIni(), 0, 7);
        }

        $tanggal = Carbon::createFromFormat('Y-m-d', $periode.'-01');
        $pengisi = ($id = $service::pengisiId()) ? Employee::with('user')->find($id) : null;
        $rekap = $pengisi ? $service->rekap($pengisi->id, $periode) : null;

        $foto = collect($rekap['hari'] ?? [])->flatMap(fn ($h) => $h['isian']->flatMap->photos);

        return view('manajer.tugas.index', [
            'periode' => $periode,
            'namaBulan' => $tanggal->translatedFormat('F Y'),
            'sebelumnya' => $tanggal->copy()->subMonth()->format('Y-m'),
            'berikutnya' => $tanggal->copy()->addMonth()->format('Y-m'),
            'hariIni' => $service->hariIni(),
            'pengisi' => $pengisi,
            'rekap' => $rekap,
            'fotoUlang' => $service->fotoUlang($foto),
            'karyawan' => Employee::query()->where('is_active', true)->orderBy('name')->get(),
            'mulai' => Settings::string('tugas.mulai'),
            'tautan' => Settings::string('tugas.tautan_opname'),
        ]);
    }

    public function atur(Request $request, TugasShiftService $service)
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'mulai' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'employee_id.required' => 'Pilih dulu siapa yang mengisi.',
        ]);

        $sebelum = ['employee_id' => $service::pengisiId(), 'mulai' => Settings::string('tugas.mulai')];

        Settings::put('tugas.employee_id', (int) $data['employee_id']);
        Settings::put('tugas.mulai', $data['mulai'] ?? $service->hariIni());

        AuditLogger::record('task.assignee_saved', null, $sebelum, $data);

        return redirect()->route('manajer.tugas.index')->with('status', 'Pengisi tugas shift disimpan.');
    }
}
