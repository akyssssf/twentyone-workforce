{{-- Rincian semua tugas satu hari. --}}
@foreach (\App\Services\Tugas\DaftarTugas::TUGAS as $kode => $tugas)
    @php $r = $isian->get($kode); @endphp
    <div class="border-t border-slate-100 px-4 py-3 sm:px-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm font-medium">
                {{ $tugas['nama'] }}
                <span class="text-xs font-normal text-slate-400">{{ $tugas['shift'] }}</span>
            </p>
            @if ($r)
                <span class="text-xs text-emerald-700">@include('tugas._waktu', ['r' => $r])</span>
            @elseif ($tugas['wajib'])
                <x-status-badge warna="amber" label="Belum diisi" />
            @else
                <x-status-badge warna="slate" label="Tidak ada" />
            @endif
        </div>

        @if ($r)
            <div class="mt-1 space-y-1 text-sm text-slate-700">
                @if ($kode === 'belanja' && ($r->data['daftar'] ?? []) !== [])
                    @php $belum = array_diff($r->data['daftar'], $r->data['dibeli'] ?? []); @endphp
                    <p>Terbeli {{ count($r->data['dibeli'] ?? []) }} dari {{ count($r->data['daftar']) }}.
                        @if ($belum !== []) <span class="text-red-700">Belum: {{ implode(', ', $belum) }}.</span> @endif
                    </p>
                @endif

                @if ($kode === 'opname')
                    @if (! empty($r->data['tautan']))
                        <p><a href="{{ $r->data['tautan'] }}" target="_blank" rel="noopener noreferrer"
                              class="font-medium text-indigo-700 underline">Buka spreadsheet</a></p>
                    @endif
                    <p>Belanja besok: {{ ($r->data['belanja'] ?? []) !== [] ? implode(', ', $r->data['belanja']) : 'tidak ada' }}.</p>
                @endif

                @if ($kode === 'omset')
                    <p class="font-medium">Rp {{ number_format((int) ($r->data['omset'] ?? 0), 0, ',', '.') }}</p>
                    <p><span class="text-slate-500">Penyebab:</span> {{ $r->data['sebab'] ?? '' }}</p>
                    <p><span class="text-slate-500">Tindakan:</span> {{ $r->data['tindakan'] ?? '' }}</p>
                @endif

                @if ($r->note)
                    <p style="white-space: pre-line">{{ $r->note }}</p>
                @endif

                @if ($r->photos->isNotEmpty())
                    <div class="flex flex-wrap gap-2 pt-1">
                        @foreach ($r->photos as $f)
                            <div class="w-20">
                                <a href="{{ route('tugas.foto', $f) }}" target="_blank">
                                    <img src="{{ route('tugas.foto', $f) }}" alt="Foto {{ $tugas['nama'] }} {{ $loop->iteration }}"
                                         loading="lazy" class="h-20 w-20 rounded-lg border border-slate-200 object-cover">
                                </a>
                                @isset($fotoUlang[$f->id])
                                    <p class="mt-0.5 text-xs text-red-700">Foto sama dengan {{ $fotoUlang[$f->id] }}</p>
                                @endisset
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </div>
@endforeach
