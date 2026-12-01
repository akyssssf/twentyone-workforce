@extends('layouts.app')
@section('title', 'Beranda')

@section('content')

<div class="mb-5 flex items-center gap-3.5 sm:mb-6">
    <x-avatar :employee="$employee" ukuran="lg" :bisa-diklik="true" />
    <div class="min-w-0">
        <h1 class="truncate text-xl font-semibold tracking-tight sm:text-2xl">Halo, {{ $employee->name }}</h1>
        <p class="mt-0.5 text-sm text-slate-500">
            {{ $employee->primaryDivision()?->name }} &middot; {{ now()->translatedFormat('l, d F Y') }}
        </p>
    </div>
</div>

@if ($tugasShift)
    <a href="{{ route('tugas.isi') }}"
       class="kartu mb-5 flex items-center gap-3 border-indigo-300 bg-indigo-50 px-4 py-3.5 transition hover:bg-indigo-100 sm:px-5">
        <div class="min-w-0 flex-1">
            <p class="text-sm font-semibold text-indigo-900">Tugas shift hari ini</p>
            <p class="text-xs text-indigo-800">
                {{ $tugasShift['terisi'] }} dari {{ $tugasShift['wajib'] }} tugas wajib terisi
                @if ($tugasShift['libur']) &middot; jadwal Anda libur @endif
            </p>
        </div>
        <span class="btn btn-kecil bg-indigo-600 text-white">Isi</span>
    </a>
@endif

{{-- Menunggu jawaban SAYA. Ditaruh paling atas karena selama belum dijawab,
     pengajuan rekan tertahan dan dia tidak bisa berbuat apa-apa. --}}
@if ($menungguJawaban->isNotEmpty())
    <div class="kartu mb-5 border-amber-300 bg-amber-50">
        <div class="kartu-judul border-amber-200">
            <h2 class="text-sm font-semibold text-amber-900">Menunggu jawaban Anda</h2>
            <x-status-badge warna="amber" :label="$menungguJawaban->count() . ' permintaan'" />
        </div>
        <div class="divide-y divide-amber-200">
            @foreach ($menungguJawaban as $p)
                <a href="{{ route('karyawan.pengajuan.show', $p) }}"
                   class="flex items-center gap-3 px-4 py-3 transition hover:bg-amber-100/60 sm:px-5">
                    <x-avatar :employee="$p->employee" ukuran="sm" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-amber-900">
                            {{ $p->employee?->name }} menunjuk Anda jadi pengganti
                        </p>
                        <p class="truncate text-xs text-amber-800">
                            {{ $p->type->label() }} &middot; {{ $p->code }}
                        </p>
                    </div>
                    <span class="btn btn-kecil bg-amber-600 text-white">Jawab</span>
                </a>
            @endforeach
        </div>
    </div>
@endif

{{-- Pengingat lembur. Isinya sengaja tidak memuat formulir kode — tempatnya
     di halaman Lembur, supaya cuma ada satu tempat memasukkan kode dan tidak
     ada yang bingung mana yang berlaku. --}}
@if ($lemburBelumAktif->isNotEmpty())
    <a href="{{ route('karyawan.lembur.index') }}"
       class="kartu mb-5 flex items-center gap-3 border-indigo-300 bg-indigo-50 px-4 py-3.5 transition hover:bg-indigo-100 sm:px-5">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-600 text-white">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path d="M12 8v4l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0z" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </span>
        <div class="min-w-0 flex-1">
            <p class="text-sm font-semibold text-indigo-900">Anda ditunjuk lembur</p>
            <p class="truncate text-xs text-indigo-800">
                {{ $lemburBelumAktif->pluck('work_date')->map(fn ($d) => $d->translatedFormat('d M'))->implode(', ') }}
                &middot; masukkan kode untuk mengaktifkan
            </p>
        </div>
        <span class="btn btn-kecil bg-indigo-600 text-white">Masukkan kode</span>
    </a>
@endif

<div class="grid gap-5 lg:grid-cols-3">
    <div class="space-y-5 lg:col-span-2">

        {{-- Hari ini --}}
        <div class="kartu">
            <div class="kartu-judul"><h2 class="font-semibold">Hari Ini</h2></div>
            <div class="kartu-isi">
                @forelse ($jadwalHariIni as $j)
                    <div class="mb-3 flex flex-wrap items-center gap-2.5 last:mb-0">
                        @if ($j->shift)
                            <span class="rounded-lg px-2.5 py-1 text-sm font-medium text-white"
                                  style="background: {{ $j->shift->color ?? '#475569' }}">
                                {{ $j->shift->name }}
                            </span>
                            @if ($j->shift->show_hours)
                                {{-- Jam khusus hari itu menang atas jam master shift: kalau
                                     yang ditampilkan jam master, karyawan datang di jam yang
                                     salah padahal jadwalnya sudah diubah. --}}
                                <span class="text-sm text-slate-600">
                                    {{ substr($j->mulaiEfektif(), 0, 5) }} – {{ substr($j->selesaiEfektif(), 0, 5) }}
                                </span>
                                @if ($j->pakaiJamKhusus())
                                    <span class="rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800">
                                        jam khusus
                                    </span>
                                @endif
                            @endif
                            @if ($j->division)
                                <span class="text-sm text-slate-400">sebagai {{ $j->division->name }}</span>
                            @endif
                        @else
                            <x-status-badge warna="slate" :label="$j->status->label()" />
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-400">Tidak ada jadwal hari ini.</p>
                @endforelse

                @foreach ($absensiHariIni as $a)
                    @php
                        $sudahPulang = (bool) $a->check_out_at;
                        $sudahMasuk = (bool) $a->check_in_at;
                        $warnaKartu = $sudahPulang
                            ? 'border border-emerald-200 bg-emerald-50'
                            : ($sudahMasuk ? 'border border-amber-200 bg-amber-50' : 'bg-slate-50');
                    @endphp
                    <div class="mt-3 rounded-xl {{ $warnaKartu }} px-3.5 py-2.5 text-sm">
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5">
                            <span class="inline-flex items-center gap-1">
                                @if ($sudahMasuk)
                                    <svg class="h-4 w-4 shrink-0 text-emerald-600" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg>
                                @endif
                                Masuk <strong class="tabular-nums">{{ $a->check_in_at?->format('H:i') ?? '—' }}</strong>
                            </span>
                            <span class="inline-flex items-center gap-1">
                                @if ($sudahPulang)
                                    <svg class="h-4 w-4 shrink-0 text-emerald-600" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" /></svg>
                                @endif
                                Pulang <strong class="tabular-nums">{{ $a->check_out_at?->format('H:i') ?? '—' }}</strong>
                                @if ($a->check_out_at && ! $a->check_out_at->isSameDay($a->work_date))
                                    <span class="text-xs text-slate-400">(+1 hari)</span>
                                @endif
                            </span>
                            @if ($a->late_minutes > 0)
                                <span class="text-amber-700">Telat {{ \App\Support\Durasi::menit($a->late_minutes) }}</span>
                            @endif
                            @if ($a->overtime_minutes > 0)
                                <span class="text-indigo-700">Lembur {{ \App\Support\Durasi::menit($a->overtime_minutes) }}</span>
                            @endif
                            <x-status-badge :warna="$a->status->color()" :label="$a->status->label()" />
                        </div>

                        {{-- Pengingat pulang: cuma muncul kalau sudah tercatat masuk
                             tapi belum ada scan pulang sama sekali — supaya tidak
                             ada yang lupa nempel jari sebelum pulang beneran. --}}
                        @if ($sudahMasuk && ! $sudahPulang)
                            <p class="mt-2 flex items-center gap-1.5 border-t border-amber-200 pt-2 text-xs font-medium text-amber-800">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 2a6 6 0 00-6 6c0 1.887-.454 3.665-1.257 5.234a.75.75 0 00.515 1.076 32.91 32.91 0 003.256.508 3.5 3.5 0 006.972 0 32.903 32.903 0 003.256-.508.75.75 0 00.515-1.076A11.448 11.448 0 0116 8a6 6 0 00-6-6zM8.05 14.943a33.54 33.54 0 003.9 0 2 2 0 01-3.9 0z" clip-rule="evenodd" /></svg>
                                Jangan lupa absen pulang sebelum selesai shift.
                            </p>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Siapa saja yang bertugas hari ini.

             Bukan sekadar informasi: inilah yang dilihat karyawan saat mau
             menunjuk pengganti, dan saat ingin tahu hari ini sedapur dengan
             siapa. --}}
        <div class="kartu">
            <div class="kartu-judul">
                <h2 class="font-semibold">Roster Hari Ini</h2>
                <span class="text-xs text-slate-500">{{ now()->translatedFormat('d M Y') }}</span>
            </div>

            @forelse ($shifts as $shift)
                @php $petugas = $rosterHariIni->get($shift->id, collect()); @endphp
                <div class="border-b border-slate-50 px-4 py-3 last:border-0 sm:px-5">
                    <div class="mb-2 flex items-center justify-between">
                        <div class="flex items-center gap-2 text-sm font-medium">
                            <span class="h-2.5 w-2.5 rounded-full" style="background: {{ $shift->color ?? '#475569' }}"></span>
                            {{ $shift->name }}
                            @if ($shift->show_hours)
                                <span class="font-normal text-slate-500">
                                    {{ substr($shift->start_time, 0, 5) }}–{{ substr($shift->end_time, 0, 5) }}
                                </span>
                            @endif
                        </div>
                        <span class="text-xs text-slate-500">{{ $petugas->count() }} orang</span>
                    </div>

                    @if ($petugas->isEmpty())
                        <p class="text-sm text-slate-400">Belum ada yang dijadwalkan.</p>
                    @else
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($petugas->sortBy(fn ($a) => $a->employee?->name) as $a)
                                <span @class([
                                    'inline-flex items-center gap-1.5 rounded-full py-1 pl-1 pr-2.5 text-xs',
                                    'bg-slate-900 text-white' => $a->employee_id === $employee->id,
                                    'bg-slate-100' => $a->employee_id !== $employee->id,
                                ])>
                                    <x-avatar :employee="$a->employee" ukuran="sm" />
                                    <span class="h-2 w-2 rounded-full" style="background: {{ $a->division?->color ?? '#94a3b8' }}"></span>
                                    {{ $a->employee_id === $employee->id ? 'Anda' : $a->employee?->name }}
                                    <span @class(['text-slate-300' => $a->employee_id === $employee->id, 'text-slate-400' => $a->employee_id !== $employee->id])>
                                        {{ $a->division?->name }}
                                    </span>
                                </span>
                            @endforeach
                        </div>
                    @endif
                </div>
            @empty
                <x-kosong pesan="Belum ada shift aktif." />
            @endforelse
        </div>

        {{-- Jadwal mendatang --}}
        <div class="kartu">
            <div class="kartu-judul">
                <h2 class="font-semibold">Jadwal Berikutnya</h2>
                <a href="{{ route('karyawan.jadwal') }}" class="text-sm text-slate-500 transition hover:text-slate-900">Sebulan</a>
            </div>
            <div class="divide-y divide-slate-50">
                @forelse ($jadwalMendatang as $j)
                    <div class="flex items-center justify-between px-4 py-2.5 text-sm sm:px-5">
                        <span>{{ $j->work_date->translatedFormat('l, d M') }}</span>
                        @if ($j->shift)
                            <span class="rounded-md px-2 py-0.5 text-xs font-medium text-white"
                                  style="background: {{ $j->shift->color ?? '#475569' }}">
                                {{ $j->shift->name }}
                            </span>
                        @else
                            <span class="text-xs text-slate-400">{{ $j->status->label() }}</span>
                        @endif
                    </div>
                @empty
                    <x-kosong pesan="Roster bulan ini belum diterbitkan." />
                @endforelse
            </div>
        </div>
    </div>

    <div class="space-y-5">

        {{-- Aksi cepat: alasan utama karyawan membuka aplikasi ini. --}}
        <div class="kartu">
            <div class="kartu-judul"><h2 class="font-semibold">Ajukan</h2></div>
            <div class="kartu-isi">
                <div class="grid grid-cols-3 gap-2">
                    @foreach ([
                        'leave' => 'Cuti / Izin',
                        'swap' => 'Tukar Shift',
                        'correction' => 'Koreksi',
                    ] as $type => $label)
                        <a href="{{ route('karyawan.pengajuan.create', $type) }}"
                           class="btn-netral min-h-16 flex-col gap-0.5 px-1 text-center text-xs leading-tight">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>

                <p class="mt-3 text-xs leading-relaxed text-slate-400">
                    Setiap pengajuan wajib menunjuk pengganti.
                    <span class="mt-1 block">
                        <strong class="text-slate-500">Lembur tidak diajukan sendiri</strong> — admin yang menunjuk,
                        lalu Anda menerima kode untuk mengaktifkannya.
                    </span>
                </p>

                <x-tombol-wa class="mt-3 w-full"
                             label="Konfirmasi ke Admin"
                             :pesan="'Halo Admin, saya ' . $employee->name . ' mau konfirmasi pengajuan saya.'" />
            </div>
        </div>

        {{-- Saldo cuti --}}
        <div class="kartu">
            <div class="kartu-judul"><h2 class="font-semibold">Saldo Cuti</h2></div>
            <div class="divide-y divide-slate-50">
                @forelse ($saldoCuti as $saldo)
                    <div class="flex items-center justify-between px-4 py-2.5 text-sm sm:px-5">
                        <span>{{ $saldo->leaveType?->name }}</span>
                        <span class="font-semibold tabular-nums">
                            {{ rtrim(rtrim(number_format($saldo->remaining(), 1), '0'), '.,') }} hari
                        </span>
                    </div>
                @empty
                    <x-kosong pesan="Belum ada saldo tercatat." />
                @endforelse
            </div>
        </div>

        {{-- Pengajuan berjalan --}}
        <div class="kartu">
            <div class="kartu-judul"><h2 class="font-semibold">Pengajuan Berjalan</h2></div>
            <div class="divide-y divide-slate-50">
                @forelse ($pengajuanTerbuka as $p)
                    <a href="{{ route('karyawan.pengajuan.show', $p) }}"
                       class="flex items-center justify-between gap-2 px-4 py-2.5 text-sm transition hover:bg-slate-50 sm:px-5">
                        <span class="truncate">{{ $p->type->shortLabel() }}</span>
                        <x-status-badge :warna="$p->status->color()" :label="$p->status->label()" />
                    </a>
                @empty
                    <x-kosong pesan="Tidak ada." />
                @endforelse
            </div>
        </div>

        @if ($slipTerbaru)
            <a href="{{ route('karyawan.slip.show', $slipTerbaru) }}" class="kartu block p-4 transition hover:bg-slate-50">
                <div class="text-xs text-slate-500">Slip gaji terbaru</div>
                <div class="mt-1 text-lg font-semibold tabular-nums">
                    Rp {{ number_format($slipTerbaru->take_home_pay, 0, ',', '.') }}
                </div>
                <div class="text-xs text-slate-400">
                    {{ $slipTerbaru->run->period->label() }}
                    @if ($slipTerbaru->total_bonus > 0)
                        &middot; bonus Rp {{ number_format($slipTerbaru->total_bonus, 0, ',', '.') }} dibayar terpisah
                    @endif
                </div>
            </a>
        @endif
    </div>
</div>

@endsection
