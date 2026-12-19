{{-- Satu isian dari DataAsesiForm. --}}
@php
    $id    = 'f-' . $f['key'];
    $name  = "d[{$f['key']}]";
    $wajib = in_array('required', $f['rules'], true);
    $lebar = in_array($f['tipe'], ['textarea', 'multi'], true) || mb_strlen($f['label']) > 60 ? 'col-12' : 'col-md-6';
@endphp
<div class="{{ $lebar }}">
    @if($f['tipe'] === 'multi')
    <div class="form-label small mb-1">{{ $f['label'] }}</div>
    @else
    <label class="form-label small mb-1" for="{{ $id }}">{{ $f['label'] }}</label>
    @endif

    @switch($f['tipe'])
        @case('textarea')
            <textarea id="{{ $id }}" name="{{ $name }}" rows="3" class="form-control form-control-sm">{{ $f['nilai'] }}</textarea>
            @break

        @case('select')
            <select id="{{ $id }}" name="{{ $name }}" class="form-select form-select-sm">
                @if(!$wajib || $f['nilai'] === null)
                <option value="">(kosong)</option>
                @endif
                @foreach($f['opsi'] as $v => $teks)
                <option value="{{ $v }}" @selected((string) $v === $f['nilai'])>{{ $teks }}</option>
                @endforeach
            </select>
            @break

        @case('multi')
            <input type="hidden" name="{{ $name }}[]" value="">
            @foreach($f['opsi'] as $v => $teks)
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="{{ $name }}[]" value="{{ $v }}" id="{{ $id }}-{{ $loop->index }}" @checked(in_array((string) $v, $f['nilai'] ?? [], true))>
                <label class="form-check-label small" for="{{ $id }}-{{ $loop->index }}">{{ $teks }}</label>
            </div>
            @endforeach
            @break

        @case('file')
            <input type="file" id="{{ $id }}" name="{{ $name }}" class="form-control form-control-sm">
            <div class="form-text">
                @if(!$f['nilai'])
                    Belum ada berkas.
                @elseif($f['url'])
                    <a href="{{ asset('storage/' . $f['nilai']) }}" target="_blank" rel="noopener">Lihat berkas sekarang</a>. Kosongkan bila tidak diganti.
                @else
                    Sudah ada berkas. Kosongkan bila tidak diganti.
                @endif
            </div>
            @break

        @case('hapus')
            @if($f['nilai'])
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="{{ $id }}" name="{{ $name }}" value="hapus">
                <span class="small">Hapus tanda tangan</span>
            </div>
            @else
            <div class="small text-muted">Belum ada.</div>
            @endif
            @break

        @default
            <input id="{{ $id }}" name="{{ $name }}" value="{{ $f['nilai'] }}" class="form-control form-control-sm"
                   type="{{ ['date' => 'date', 'datetime' => 'datetime-local', 'uang' => 'number', 'password' => 'password'][$f['tipe']] ?? 'text' }}"
                   @if($f['tipe'] === 'uang') step="any" min="0" @endif
                   @if($f['tipe'] === 'password') autocomplete="new-password" @endif>
    @endswitch

    @if($f['bantuan'])
    <div class="form-text">{{ $f['bantuan'] }}</div>
    @endif
</div>
