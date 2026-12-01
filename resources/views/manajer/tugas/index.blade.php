@extends('layouts.app')
@section('title', 'Tugas Shift')
@section('lebar', 'max-w-3xl')

@section('content')
@php
    $badge = [
        'lengkap' => ['emerald', 'Lengkap'],
        'kurang' => ['amber', 'Kurang'],
        'kosong' => ['red', 'Kosong'],
        'libur' => ['slate', 'Libur'],
        'berjalan' => ['sky', 'Berjalan'],
    ];
    $wajib = \App\Services\Tugas\DaftarTugas::kodeWajib();
@endphp

<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div>
        <h2 class="text-xl font-semibold tracking-tight">Tugas Shift{{ $pengisi ? ': '.$pengisi->name : '' }}</h2>
        <p class="text-sm text-slate-500">{{ $namaBulan }}</p>
        @if ($tautan !== '')
            <a href="{{ $tautan }}" target="_blank" rel="noopener noreferrer"
               class="text-sm font-medium text-indigo-700 underline">Buka spreadsheet stok</a>
        @endif
    </div>
    <div class="flex items-center gap-2">
        <a href="{{ route('manajer.tugas.index', ['bulan' => $sebelumnya]) }}" class="btn-netral btn-kecil">&larr; Bulan lalu</a>
        <a href="{{ route('manajer.tugas.index', ['bulan' => $berikutnya]) }}" class="btn-netral btn-kecil">Bulan depan &rarr;</a>
    </div>
</div>

@if ($pengisi && ! $pengisi->user)
    <div class="pemberitahuan mb-5 border-amber-200 bg-amber-50 text-amber-800">
        {{ $pengisi->name }} belum punya akun login, jadi belum bisa mengisi.
        Buat dulu lewat <span class="font-mono">php artisan employee:akun {{ $pengisi->pin_device }}</span>.
    </div>
@endif

@if (! $pengisi)
    <div class="pemberitahuan mb-5 border-amber-200 bg-amber-50 text-amber-800">
        Pilih dulu siapa yang mengisi di bagian bawah halaman ini.
    </div>
@else
    <div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach (['lengkap', 'kurang', 'kosong', 'libur'] as $s)
            <div class="kartu px-4 py-3">
                <p class="text-xs text-slate-500">{{ $badge[$s][1] }}</p>
                <p class="text-2xl font-semibold tabular-nums">{{ $rekap['jumlah'][$s] }}</p>
            </div>
        @endforeach
    </div>

    @forelse ($rekap['hari'] as $h)
        @php
            $terisi = $h['isian']->keys()->intersect($wajib)->count();
            $adaUlang = $h['isian']->flatMap->photos->contains(fn ($f) => isset($fotoUlang[$f->id]));
        @endphp
        <details class="kartu mb-3 overflow-hidden" @if ($h['tanggal'] === $hariIni) open @endif>
            <summary class="cursor-pointer px-4 py-3 sm:px-5">
                <span style="line-height: 1.9">
                    <span class="text-sm font-semibold">
                        {{ \Illuminate\Support\Carbon::parse($h['tanggal'])->translatedFormat('D, d M') }}
                    </span>
                    <x-status-badge :warna="$badge[$h['status']][0]" :label="$badge[$h['status']][1]" />
                    <span class="text-xs text-slate-500">{{ $terisi }}/{{ count($wajib) }} tugas</span>
                    <x-status-badge :warna="$h['isian']->has('opname') ? 'emerald' : 'slate'"
                                    :label="$h['isian']->has('opname') ? 'Sudah stock opname' : 'Belum stock opname'" />
                    @if ($adaUlang)
                        <x-status-badge warna="red" label="Foto dipakai ulang" />
                    @endif
                </span>
                @if ($h['omset'])
                    <span class="mt-1 block text-xs text-slate-600">
                        Omset Rp {{ number_format($h['omset']['nilai'], 0, ',', '.') }}
                        @if ($h['omset']['selisih'] !== null)
                            <span class="{{ $h['omset']['selisih'] < 0 ? 'text-red-700' : 'text-emerald-700' }}">
                                ({{ $h['omset']['selisih'] < 0 ? 'turun' : ($h['omset']['selisih'] > 0 ? 'naik' : 'sama') }}
                                Rp {{ number_format(abs($h['omset']['selisih']), 0, ',', '.') }})
                            </span>
                        @endif
                    </span>
                @endif
            </summary>
            @include('manajer.tugas._rincian', ['isian' => $h['isian']])
        </details>
    @empty
        <div class="kartu"><x-kosong pesan="Belum ada hari yang dihitung di bulan ini." /></div>
    @endforelse
@endif

<form method="POST" action="{{ route('manajer.tugas.atur') }}" class="kartu mt-6">
    @csrf
    <div class="kartu-judul"><h2 class="font-semibold">Pengaturan</h2></div>
    <div class="kartu-isi space-y-4">
        <div>
            <label class="label mb-1" for="employee_id">Siapa yang mengisi</label>
            <select id="employee_id" name="employee_id" required class="kolom">
                <option value="">Pilih karyawan</option>
                @foreach ($karyawan as $k)
                    <option value="{{ $k->id }}" @selected($pengisi?->id === $k->id)>{{ $k->name }} (PIN {{ $k->pin_device }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="label mb-1" for="mulai">Mulai dihitung tanggal</label>
            <input id="mulai" type="date" name="mulai" class="kolom" value="{{ $mulai ?: $hariIni }}">
            <p class="mt-1 text-xs text-slate-500">Tanggal sebelum ini tidak dianggap kosong. Hari libur diambil dari roster.</p>
        </div>
        <button type="submit" class="btn-utama">Simpan</button>
    </div>
</form>

@endsection
