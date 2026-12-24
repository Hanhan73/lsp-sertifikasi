{{--
    Isian uang harian satu jadwal (opsional, dicentang bendahara).
    Variabel: $sid (schedule id), $checked (bool), $perHari (int), $hari (int), $prefix (id unik form)
--}}
@php
    $maxHari = (int) config('honor.uang_harian_max_hari', 31);
@endphp
<div class="uang-harian-box mt-2" data-schedule="{{ $sid }}">
    <div class="form-check form-switch mb-1">
        <input class="form-check-input uang-harian-check" type="checkbox" role="switch"
               name="uang_harian[{{ $sid }}]" value="1"
               id="{{ $prefix }}_uh_{{ $sid }}" @checked($checked)>
        <label class="form-check-label small" for="{{ $prefix }}_uh_{{ $sid }}">
            <i class="bi bi-cash-coin me-1 text-success"></i>Ada uang harian
        </label>
    </div>
    <div class="uang-harian-fields d-flex align-items-center gap-2 flex-wrap ms-1 {{ $checked ? '' : 'd-none' }}">
        <div class="input-group input-group-sm" style="max-width:170px;">
            <span class="input-group-text">Rp</span>
            <input type="text" inputmode="numeric"
                   name="uang_harian_per_hari[{{ $sid }}]"
                   class="form-control font-monospace uang-harian-nominal"
                   value="{{ number_format($perHari, 0, ',', '.') }}"
                   aria-label="Uang harian per hari" @disabled(!$checked)>
        </div>
        <span class="small text-muted">&times;</span>
        <div class="input-group input-group-sm" style="max-width:110px;">
            <input type="number" min="1" max="{{ $maxHari }}" step="1"
                   name="uang_harian_hari[{{ $sid }}]"
                   class="form-control uang-harian-hari"
                   value="{{ $hari }}" aria-label="Jumlah hari" @disabled(!$checked)>
            <span class="input-group-text">hari</span>
        </div>
        <span class="small text-muted">=
            <strong class="text-dark uang-harian-total">Rp {{ number_format($perHari * $hari, 0, ',', '.') }}</strong>
        </span>
    </div>
    @foreach(["uang_harian_per_hari.{$sid}", "uang_harian_hari.{$sid}"] as $key)
        @if(($bag ?? null) ? $errors->getBag($bag)->has($key) : $errors->has($key))
        <div class="text-danger small mt-1">
            {{ ($bag ?? null) ? $errors->getBag($bag)->first($key) : $errors->first($key) }}
        </div>
        @endif
    @endforeach
</div>
