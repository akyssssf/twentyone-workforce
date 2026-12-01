<?php

namespace App\Services\Tugas;

/**
 * Daftar tugas shift manajer, disusun dari jawaban manajernya sendiri.
 *
 *  - wajib: ikut menentukan hari itu "Lengkap" atau tidak;
 *  - foto / catatan: 'wajib', 'opsional', atau null (tidak ada isiannya);
 *  - banyak_foto: beberapa foto boleh dipilih dan disimpan sekaligus.
 */
class DaftarTugas
{
    public const SHIFT = ['pagi' => 'Shift Pagi', 'malam' => 'Shift Malam'];

    public const TUGAS = [
        'belanja' => [
            'shift' => 'pagi', 'nama' => 'Belanja bahan', 'wajib' => true,
            'petunjuk' => 'Centang yang sudah dibeli, lalu foto nota atau barangnya.',
            'foto' => 'wajib', 'catatan' => 'opsional', 'label_catatan' => 'Catatan belanja',
        ],
        'gramasi' => [
            'shift' => 'pagi', 'nama' => 'Gramasi', 'wajib' => false,
            'petunjuk' => 'Gramasi sudah baku. Diisi hanya kalau ada perubahan.',
            'foto' => 'opsional', 'catatan' => 'wajib', 'label_catatan' => 'Menu yang berubah, dari berapa jadi berapa',
        ],
        'briefing' => [
            'shift' => 'pagi', 'nama' => 'Briefing', 'wajib' => true,
            'petunjuk' => 'Tulis poin yang disampaikan ke tim.',
            'foto' => 'opsional', 'catatan' => 'wajib', 'label_catatan' => 'Poin briefing',
        ],
        'menu' => [
            'shift' => 'pagi', 'nama' => 'Develop menu', 'wajib' => false,
            'petunjuk' => 'Diisi kalau hari ini ada pengembangan menu.',
            'foto' => 'opsional', 'catatan' => 'wajib', 'label_catatan' => 'Yang dikembangkan',
        ],
        'opname' => [
            'shift' => 'malam', 'nama' => 'Stock opname', 'wajib' => true,
            'petunjuk' => 'Isi lembar opname, lalu foto lembar bar dan kitchen. Pilih semua fotonya sekaligus, lalu Simpan.',
            'foto' => 'wajib', 'banyak_foto' => true, 'catatan' => 'opsional', 'label_catatan' => 'Catatan opname',
        ],
        'evaluasi' => [
            'shift' => 'malam', 'nama' => 'Evaluasi program', 'wajib' => true,
            'petunjuk' => 'Program apa yang berjalan, apa yang bermasalah.',
            'foto' => 'opsional', 'catatan' => 'wajib', 'label_catatan' => 'Hasil evaluasi',
        ],
        'omset' => [
            'shift' => 'malam', 'nama' => 'Omset naik / turun', 'wajib' => true,
            'petunjuk' => 'Isi omset hari ini, penyebabnya, dan tindakan berikutnya.',
            'foto' => null, 'catatan' => null, 'label_catatan' => null,
        ],
    ];

    /** @return list<string> */
    public static function kodeWajib(): array
    {
        return array_keys(array_filter(self::TUGAS, fn (array $t) => $t['wajib']));
    }

    public static function nama(string $kode): string
    {
        return self::TUGAS[$kode]['nama'] ?? $kode;
    }
}
