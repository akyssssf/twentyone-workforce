<?php

namespace App\Services\Tugas;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Menyimpan foto bukti ke disk privat, dikecilkan kalau bisa.
 *
 * Peramban sudah mengecilkan fotonya sebelum mengunggah; ini lapis kedua untuk
 * ponsel yang skripnya gagal jalan. Kalau server tidak punya GD atau fotonya
 * terlalu besar untuk dibuka di memori, berkas aslinya disimpan apa adanya —
 * bukti yang besar lebih baik daripada bukti yang hilang.
 */
class SimpanFoto
{
    protected const SISI_MAKS = 1600;

    protected const PIKSEL_MAKS = 24_000_000;

    /** @return array{path: string, hash: string} */
    public function simpan(UploadedFile $berkas, string $tanggal): array
    {
        $asli = (string) file_get_contents($berkas->getRealPath());
        $kecil = $this->kecilkan($asli, $berkas->getRealPath());

        $ekstensi = $kecil !== null ? 'jpg' : ($berkas->guessExtension() ?: 'jpg');
        $path = 'tugas/'.substr($tanggal, 0, 7).'/'.Str::uuid().'.'.$ekstensi;

        Storage::disk('local')->put($path, $kecil ?? $asli);

        return ['path' => $path, 'hash' => sha1($asli)];
    }

    protected function kecilkan(string $isi, string $lokasi): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $info = @getimagesize($lokasi);

        if ($info === false || $info[0] * $info[1] > self::PIKSEL_MAKS) {
            return null;
        }

        $gambar = @imagecreatefromstring($isi);

        if ($gambar === false) {
            return null;
        }

        // Foto ponsel sering disimpan miring, arahnya cuma dicatat di EXIF.
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $putar = match ((int) (@exif_read_data($lokasi)['Orientation'] ?? 1)) {
                3 => 180, 6 => -90, 8 => 90, default => 0,
            };

            if ($putar !== 0) {
                $gambar = imagerotate($gambar, $putar, 0);
            }
        }

        $lebar = imagesx($gambar);
        $tinggi = imagesy($gambar);
        $skala = min(1, self::SISI_MAKS / max($lebar, $tinggi));
        $l = max(1, (int) round($lebar * $skala));
        $t = max(1, (int) round($tinggi * $skala));

        // Latar putih: PNG transparan jadi hitam kalau langsung disimpan JPEG.
        $kanvas = imagecreatetruecolor($l, $t);
        imagefill($kanvas, 0, 0, imagecolorallocate($kanvas, 255, 255, 255));
        imagecopyresampled($kanvas, $gambar, 0, 0, 0, 0, $l, $t, $lebar, $tinggi);

        ob_start();
        imagejpeg($kanvas, null, 80);

        return (string) ob_get_clean() ?: null;
    }
}
