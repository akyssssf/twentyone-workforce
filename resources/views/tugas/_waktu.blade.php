{{-- Jam diisi menurut server. Lewat tengah malam diberi tanggalnya. --}}
@php
    $zona = config('attendance.timezone', 'Asia/Jakarta');
    $jam = function ($waktu) use ($zona, $r) {
        $w = $waktu->copy()->setTimezone($zona);

        return $w->format($w->toDateString() === $r->work_date ? 'H:i' : 'd/m H:i');
    };
@endphp
Diisi {{ $jam($r->created_at) }}@if ($r->updated_at->diffInSeconds($r->created_at, true) >= 60), diubah {{ $jam($r->updated_at) }}@endif
