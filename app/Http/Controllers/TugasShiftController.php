<?php

namespace App\Http\Controllers;

use App\Models\TaskReport;
use App\Models\TaskReportPhoto;
use App\Services\Audit\AuditLogger;
use App\Services\Tugas\DaftarTugas;
use App\Services\Tugas\SimpanFoto;
use App\Services\Tugas\TugasShiftService;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Pengisian bukti tugas shift.
 *
 * Sengaja di luar area /karyawan dan /manajer: yang menentukan boleh mengisi
 * adalah penunjukan di setelan, entah akunnya karyawan atau admin.
 *
 * Hanya hari operasional yang sedang berjalan yang bisa diisi. Mengisi mundur
 * akan membuat catatan jamnya tidak lagi membuktikan apa-apa.
 */
class TugasShiftController extends Controller
{
    protected const FOTO_MAKS = 6;

    public function index(Request $request, TugasShiftService $service)
    {
        abort_unless($service::bolehMengisi($request->user()), 403, 'Halaman ini hanya untuk yang ditunjuk mengisi tugas shift.');

        $id = (int) $request->user()->employee_id;
        $tanggal = $service->hariIni();
        $isian = $service->isian($id, $tanggal);

        return view('tugas.isi', [
            'tanggal' => $tanggal,
            'judulTanggal' => Carbon::parse($tanggal)->translatedFormat('l, d F Y'),
            'isian' => $isian,
            'libur' => $service->libur($id, $tanggal),
            'belanja' => $service->daftarBelanja($id, $tanggal),
            'tautan' => Settings::string('tugas.tautan_opname'),
            'omset' => $service->perubahanOmset($id, $isian->get('omset')),
        ]);
    }

    public function simpan(Request $request, string $tugas, TugasShiftService $service, SimpanFoto $penyimpan)
    {
        abort_unless($service::bolehMengisi($request->user()), 403);

        $definisi = DaftarTugas::TUGAS[$tugas] ?? abort(404);
        $id = (int) $request->user()->employee_id;
        $tanggal = $service->hariIni();

        if ($request->input('tanggal') !== $tanggal) {
            return redirect()->route('tugas.isi')
                ->withErrors(['tanggal' => 'Harinya sudah berganti. Periksa tanggal di atas, lalu isi ulang.']);
        }

        if ($tugas === 'omset') {
            // "Rp 2.500.000" dan "2500000" sama-sama diterima. Bentuk lain
            // ("2,5 juta") dibiarkan utuh supaya ditolak, bukan salah dibaca.
            $request->merge(['omset' => preg_replace('/^rp|[\s.]|,00$/i', '', trim((string) $request->input('omset')))]);
        }

        $lama = $service->isian($id, $tanggal)->get($tugas);
        $punyaFoto = $lama?->photos->count() ?? 0;

        $aturan = ['catatan' => ['nullable', 'string', 'max:2000']];

        if ($definisi['catatan'] === 'wajib') {
            $aturan['catatan'][0] = 'required';
        }

        $banyak = $definisi['banyak_foto'] ?? false;

        if ($definisi['foto'] !== null) {
            $wajib = $definisi['foto'] === 'wajib' && $punyaFoto === 0 ? 'required' : 'nullable';
            $berkasFoto = ['file', 'mimes:jpg,jpeg,png,webp', 'max:8192'];

            if ($banyak) {
                $aturan['foto'] = [$wajib, 'array', 'max:'.self::FOTO_MAKS];
                $aturan['foto.*'] = $berkasFoto;
            } else {
                $aturan['foto'] = [$wajib, ...$berkasFoto];
            }
        }

        if ($tugas === 'belanja') {
            $aturan['dibeli'] = ['array'];
            $aturan['dibeli.*'] = ['string', 'max:120'];
        }

        if ($tugas === 'opname') {
            $aturan['tautan'] = ['nullable', 'url', 'starts_with:https://docs.google.com/', 'max:500'];
            $aturan['belanja_besok'] = ['nullable', 'string', 'max:3000'];
        }

        if ($tugas === 'omset') {
            $aturan['omset'] = ['required', 'integer', 'min:0', 'max:10000000000'];
            $aturan['sebab'] = ['required', 'string', 'max:1000'];
            $aturan['tindakan'] = ['required', 'string', 'max:1000'];
        }

        $nama = $definisi['nama'];

        $input = $request->validate($aturan, [
            'catatan.required' => "{$nama}: {$definisi['label_catatan']} belum diisi.",
            'foto.required' => "{$nama}: foto wajib disertakan.",
            'foto.uploaded' => "{$nama}: foto gagal terunggah, kemungkinan terlalu besar. Coba ambil ulang.",
            'foto.mimes' => "{$nama}: berkas harus berupa foto (JPG, PNG, atau WEBP).",
            'foto.max' => $banyak
                ? "{$nama}: maksimal ".self::FOTO_MAKS.' foto.'
                : "{$nama}: foto lebih dari 8 MB.",
            'foto.*.uploaded' => "{$nama}: ada foto yang gagal terunggah, kemungkinan terlalu besar. Coba ambil ulang.",
            'foto.*.mimes' => "{$nama}: berkas harus berupa foto (JPG, PNG, atau WEBP).",
            'foto.*.max' => "{$nama}: ada foto yang lebih dari 8 MB.",
            'tautan.url' => "{$nama}: tautan spreadsheet tidak valid.",
            'tautan.starts_with' => "{$nama}: tautannya harus diawali https://docs.google.com/.",
            'omset.required' => "{$nama}: angka omset belum diisi.",
            'omset.integer' => "{$nama}: omset ditulis angka penuh, misalnya 2500000.",
            'sebab.required' => "{$nama}: penyebabnya belum diisi.",
            'tindakan.required' => "{$nama}: tindakannya belum diisi.",
        ]);

        // Kolom yang tidak ikut terkirim berarti tautannya tidak disentuh.
        if ($tugas === 'opname' && $request->has('tautan')) {
            $this->simpanTautan((string) ($input['tautan'] ?? ''));
        }

        $data = match ($tugas) {
            'belanja' => $this->dataBelanja($service->daftarBelanja($id, $tanggal)['barang'], $input['dibeli'] ?? []),
            'opname' => ['belanja' => $this->baris($input['belanja_besok'] ?? '')],
            'omset' => [
                'omset' => (int) $input['omset'],
                'sebab' => $input['sebab'],
                'tindakan' => $input['tindakan'],
            ],
            default => null,
        };

        $laporan = TaskReport::updateOrCreate(
            ['employee_id' => $id, 'work_date' => $tanggal, 'task_code' => $tugas],
            ['note' => $input['catatan'] ?? null, 'data' => $data],
        );

        $pesan = "{$nama} tersimpan.";

        $pesan .= $this->tambahFoto($laporan, Arr::wrap($request->file('foto')), $tanggal, $penyimpan);

        return redirect()->to(route('tugas.isi').'#tugas-'.$tugas)->with('status', $pesan);
    }

    protected function simpanTautan(string $baru): void
    {
        $lama = Settings::string('tugas.tautan_opname');

        if ($baru === $lama) {
            return;
        }

        Settings::put('tugas.tautan_opname', $baru);
        AuditLogger::record('task.sheet_link_saved', null, ['tautan' => $lama], ['tautan' => $baru]);
    }

    /**
     * Foto cuma bisa ditambah, tidak bisa dihapus: ini bukti.
     *
     * @param  list<UploadedFile>  $daftar
     * @return string keterangan untuk foto yang tidak ikut disimpan
     */
    protected function tambahFoto(TaskReport $laporan, array $daftar, string $tanggal, SimpanFoto $penyimpan): string
    {
        $kembar = $kelebihan = 0;

        foreach ($daftar as $berkas) {
            if ($laporan->photos()->where('hash', sha1_file($berkas->getRealPath()))->exists()) {
                $kembar++;
            } elseif ($laporan->photos()->count() >= self::FOTO_MAKS) {
                $kelebihan++;
            } else {
                $laporan->photos()->create($penyimpan->simpan($berkas, $tanggal));
                $laporan->touch();
            }
        }

        return ($kembar > 0 ? " {$kembar} foto yang sama sudah ada, tidak disimpan dua kali." : '')
            .($kelebihan > 0 ? " {$kelebihan} foto tidak disimpan: maksimal ".self::FOTO_MAKS.' per tugas.' : '');
    }

    public function foto(Request $request, TaskReportPhoto $foto)
    {
        $user = $request->user();

        abort_unless(
            $user->isManagement() || (int) $user->employee_id === (int) $foto->report->employee_id,
            403,
        );

        abort_unless(Storage::disk('local')->exists($foto->path), 404);

        return Storage::disk('local')->response($foto->path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    /**
     * Daftarnya disalin ke isian, supaya "apa yang belum terbeli hari itu"
     * tetap terbaca walau daftar besoknya sudah lain.
     *
     * @param  list<string>  $daftar
     * @param  list<string>  $dibeli
     * @return array{daftar: list<string>, dibeli: list<string>}
     */
    protected function dataBelanja(array $daftar, array $dibeli): array
    {
        return [
            'daftar' => $daftar,
            'dibeli' => array_values(array_intersect($daftar, $dibeli)),
        ];
    }

    /** @return list<string> */
    protected function baris(string $teks): array
    {
        return collect(preg_split('/\r\n|\r|\n/', $teks))
            ->map(fn (string $b) => mb_substr(trim($b, " \t-•"), 0, 120))
            ->filter()
            ->unique()
            ->values()
            ->take(60)
            ->all();
    }
}
