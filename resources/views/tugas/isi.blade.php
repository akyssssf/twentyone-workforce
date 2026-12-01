@extends('layouts.app')
@section('title', 'Tugas Shift')
@section('lebar', 'max-w-3xl')

@section('content')

<div class="mb-4">
    <h2 class="text-xl font-semibold tracking-tight">{{ $judulTanggal }}</h2>
    <p class="mt-1 text-sm text-slate-500">
        Simpan tiap tugas setelah dikerjakan. Jam simpan tercatat otomatis.
        Hanya hari ini yang bisa diisi, sampai jam 06.00 besok.
    </p>
</div>

@if ($libur)
    <div class="pemberitahuan mb-5 border-sky-200 bg-sky-50 text-sky-800">
        Jadwal Anda hari ini libur, jadi tidak wajib diisi.
    </div>
@endif

@foreach (\App\Services\Tugas\DaftarTugas::SHIFT as $kodeShift => $namaShift)
    <h3 class="mb-2 mt-6 text-sm font-semibold uppercase tracking-wide text-slate-500">{{ $namaShift }}</h3>

    @foreach (\App\Services\Tugas\DaftarTugas::TUGAS as $kode => $tugas)
        @continue($tugas['shift'] !== $kodeShift)
        @php
            $r = $isian->get($kode);
            // old() hanya dipakai di kartu yang baru saja gagal disimpan.
            $lama = fn (string $kunci, $bawaan = null) => old('_tugas') === $kode ? old($kunci, $bawaan) : $bawaan;
        @endphp

        <div id="tugas-{{ $kode }}" class="kartu mb-4">
            <div class="kartu-judul">
                <div class="min-w-0">
                    <h4 class="font-semibold">{{ $tugas['nama'] }}</h4>
                    <p class="text-xs text-slate-500">{{ $tugas['petunjuk'] }}</p>
                </div>
                @if ($r)
                    <x-status-badge warna="emerald" label="Terisi" />
                @elseif ($tugas['wajib'])
                    <x-status-badge warna="amber" label="Belum" />
                @else
                    <x-status-badge warna="slate" label="Opsional" />
                @endif
            </div>

            <form method="POST" action="{{ route('tugas.simpan', $kode) }}" enctype="multipart/form-data"
                  class="kartu-isi space-y-4">
                @csrf
                <input type="hidden" name="tanggal" value="{{ $tanggal }}">
                <input type="hidden" name="_tugas" value="{{ $kode }}">

                @if ($kode === 'belanja')
                    @php
                        // Sesudah disimpan, yang dipakai daftar yang ikut tersimpan.
                        $daftar = $belanja['barang'];
                        $dicentang = (array) $lama('dibeli', $r->data['dibeli'] ?? []);
                    @endphp
                    @if ($daftar === [])
                        <p class="text-sm text-slate-500">Belum ada daftar belanja dari stock opname sebelumnya.</p>
                    @else
                        <fieldset>
                            <legend class="label mb-1">
                                Daftar dari opname {{ \Illuminate\Support\Carbon::parse($belanja['tanggal'])->translatedFormat('d M') }}
                            </legend>
                            @foreach ($daftar as $barang)
                                <label class="flex items-center gap-3 py-2.5 text-sm">
                                    <input type="checkbox" name="dibeli[]" value="{{ $barang }}" class="h-5 w-5"
                                           @checked(in_array($barang, $dicentang, true))>
                                    <span>{{ $barang }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endif
                @endif

                @if ($kode === 'opname')
                    <div>
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="label mb-1">Spreadsheet stok</p>
                                @if ($tautan !== '')
                                    <a href="{{ $tautan }}" target="_blank" rel="noopener noreferrer"
                                       class="text-sm font-medium text-indigo-700 underline">Buka spreadsheet</a>
                                @else
                                    <p class="text-xs text-slate-500">Belum ada tautan. Isi sekali, seterusnya tersimpan.</p>
                                @endif
                            </div>
                            @if ($tautan !== '')
                                <button type="button" class="btn-netral btn-kecil" data-ubah="tautan"
                                        aria-label="Ubah tautan spreadsheet" title="Ubah tautan">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                                    </svg>
                                </button>
                            @endif
                        </div>
                        <input id="tautan" type="url" name="tautan" aria-label="Tautan Google Spreadsheet"
                               class="kolom mt-2 {{ $tautan !== '' && ! $errors->has('tautan') ? 'hidden' : '' }}"
                               placeholder="https://docs.google.com/spreadsheets/…"
                               value="{{ $lama('tautan', $tautan) }}">
                    </div>
                    <div>
                        <label class="label mb-1" for="belanja_besok">Daftar belanja besok (satu barang per baris)</label>
                        <textarea id="belanja_besok" name="belanja_besok" rows="5" class="kolom"
                                  placeholder="Susu 2 karton&#10;Es batu&#10;Cup 16oz">{{ $lama('belanja_besok', implode("\n", $r->data['belanja'] ?? [])) }}</textarea>
                        <p class="mt-1 text-xs text-slate-500">Daftar ini muncul di tugas Belanja besok pagi. Kosongkan kalau tidak ada.</p>
                    </div>
                @endif

                @if ($kode === 'omset')
                    <div>
                        <label class="label mb-1" for="omset">Omset hari ini (Rp)</label>
                        <input id="omset" type="text" inputmode="numeric" name="omset" required class="kolom"
                               placeholder="2500000" value="{{ $lama('omset', $r->data['omset'] ?? '') }}">
                        @if ($omset && $omset['selisih'] !== null)
                            <p class="mt-1 text-xs {{ $omset['selisih'] < 0 ? 'text-red-700' : 'text-emerald-700' }}">
                                {{ $omset['selisih'] < 0 ? 'Turun' : ($omset['selisih'] > 0 ? 'Naik' : 'Sama') }}
                                Rp {{ number_format(abs($omset['selisih']), 0, ',', '.') }}
                                dibanding {{ \Illuminate\Support\Carbon::parse($omset['pembanding'])->translatedFormat('d M') }}
                            </p>
                        @endif
                    </div>
                    <div>
                        <label class="label mb-1" for="sebab">Penyebab naik atau turun</label>
                        <textarea id="sebab" name="sebab" rows="3" required maxlength="1000" class="kolom">{{ $lama('sebab', $r->data['sebab'] ?? '') }}</textarea>
                    </div>
                    <div>
                        <label class="label mb-1" for="tindakan">Tindakan berikutnya</label>
                        <textarea id="tindakan" name="tindakan" rows="2" required maxlength="1000" class="kolom">{{ $lama('tindakan', $r->data['tindakan'] ?? '') }}</textarea>
                    </div>
                @endif

                @if ($tugas['catatan'] !== null)
                    <div>
                        <label class="label mb-1" for="catatan-{{ $kode }}">
                            {{ $tugas['label_catatan'] }}{{ $tugas['catatan'] === 'opsional' ? ' (opsional)' : '' }}
                        </label>
                        <textarea id="catatan-{{ $kode }}" name="catatan" rows="3" maxlength="2000" class="kolom"
                                  @required($tugas['catatan'] === 'wajib')>{{ $lama('catatan', $r?->note) }}</textarea>
                    </div>
                @endif

                @if ($tugas['foto'] !== null)
                    @php $banyak = $tugas['banyak_foto'] ?? false; @endphp
                    <div>
                        <label class="label mb-1" for="foto-{{ $kode }}">
                            {{ $r && $r->photos->isNotEmpty() ? 'Tambah foto' : 'Foto' }}{{ $tugas['foto'] === 'opsional' ? ' (opsional)' : '' }}
                        </label>
                        @if ($r && $r->photos->isNotEmpty())
                            <div class="mb-2 flex flex-wrap gap-2">
                                @foreach ($r->photos as $f)
                                    <a href="{{ route('tugas.foto', $f) }}" target="_blank">
                                        <img src="{{ route('tugas.foto', $f) }}" alt="Foto {{ $tugas['nama'] }} {{ $loop->iteration }}"
                                             loading="lazy" class="h-20 w-20 rounded-lg border border-slate-200 object-cover">
                                    </a>
                                @endforeach
                            </div>
                        @endif
                        {{-- Tanpa capture untuk yang banyak foto: dengan capture, ponsel
                             langsung membuka kamera dan hanya bisa satu foto. --}}
                        <input id="foto-{{ $kode }}" type="file" name="{{ $banyak ? 'foto[]' : 'foto' }}" accept="image/*"
                               @if ($banyak) multiple @else capture="environment" @endif
                               data-kecilkan class="block w-full text-sm"
                               @required($tugas['foto'] === 'wajib' && (! $r || $r->photos->isEmpty()))>
                        @if ($banyak)
                            <p class="mt-1 text-xs text-slate-500">Bisa pilih beberapa foto sekaligus, maksimal 6.</p>
                        @endif
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-xs text-slate-500">
                        @if ($r) @include('tugas._waktu', ['r' => $r]) @endif
                    </p>
                    <button type="submit" class="btn-utama">{{ $r ? 'Simpan perubahan' : 'Simpan' }}</button>
                </div>
            </form>
        </div>
    @endforeach
@endforeach

{{-- Foto kamera ponsel 3–8 MB: dikecilkan di ponsel dulu, supaya cepat di
     jaringan seluler dan tidak ditolak batas unggah server. Kalau langkah ini
     gagal, berkas aslinya tetap dikirim. --}}
<script>
    document.querySelectorAll('button[data-ubah]').forEach((tombol) => {
        tombol.addEventListener('click', () => {
            const kolom = document.getElementById(tombol.dataset.ubah);
            kolom.classList.toggle('hidden');
            if (!kolom.classList.contains('hidden')) kolom.focus();
        });
    });

    document.querySelectorAll('input[data-kecilkan]').forEach((kolom) => {
        kolom.addEventListener('change', async () => {
            const daftar = Array.from(kolom.files);
            const tombol = kolom.form.querySelector('button[type="submit"]');
            if (!daftar.length || !window.createImageBitmap) return;

            const label = tombol.textContent;
            tombol.disabled = true;
            tombol.textContent = 'Menyiapkan foto…';

            const kecilkan = async (berkas, nomor) => {
                try {
                    const gambar = await createImageBitmap(berkas, { imageOrientation: 'from-image' });
                    const skala = Math.min(1, 1600 / Math.max(gambar.width, gambar.height));
                    const kanvas = document.createElement('canvas');
                    kanvas.width = Math.round(gambar.width * skala);
                    kanvas.height = Math.round(gambar.height * skala);
                    kanvas.getContext('2d').drawImage(gambar, 0, 0, kanvas.width, kanvas.height);

                    const hasil = await new Promise((selesai) => kanvas.toBlob(selesai, 'image/jpeg', 0.8));

                    if (hasil && hasil.size < berkas.size) {
                        return new File([hasil], `foto-${nomor}.jpg`, { type: 'image/jpeg' });
                    }
                } catch (e) {
                    // Format yang tidak bisa dibaca peramban dikirim apa adanya.
                }

                return berkas;
            };

            try {
                const wadah = new DataTransfer();
                // Satu per satu: beberapa foto kamera sekaligus bisa menghabiskan memori ponsel.
                for (const [i, berkas] of daftar.entries()) {
                    wadah.items.add(await kecilkan(berkas, i + 1));
                }
                kolom.files = wadah.files;
            } catch (e) {
                // Peramban tanpa DataTransfer mengirim berkas aslinya.
            } finally {
                tombol.disabled = false;
                tombol.textContent = label;
            }
        });
    });
</script>

@endsection
