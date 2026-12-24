{{-- Isi jawaban surveilans (read-only). Dipakai admin & Manajer Mutu. Butuh $cfg, $jawaban, $surveilans. --}}
@php $likert = $cfg['likert']; @endphp

@foreach($cfg['sections'] as $section)
<h6 class="fw-bold mt-3 mb-2 small text-primary">{{ $section['title'] }}</h6>
<table class="table table-sm table-bordered small mb-2">
    @foreach($section['questions'] as $q)
    @php $v = $jawaban[$q['key']] ?? null; @endphp
    @if($q['type'] === 'likert')
        <tr class="table-light"><th style="width:36px;" class="text-center">No.</th><th>Pernyataan</th><th class="text-center" style="width:150px;">Nilai</th></tr>
        @foreach($q['statements'] as $i => $s)
        <tr>
            <td class="text-center">{{ $i + 1 }}</td>
            <td>{{ $s }}</td>
            <td class="text-center">
                @if(isset($v[$i]))<strong>{{ $v[$i] }}</strong> <span class="text-muted">– {{ $likert[$v[$i]] ?? '' }}</span>@else - @endif
            </td>
        </tr>
        @endforeach
    @elseif($q['type'] === 'agree')
        <tr><td colspan="3">
            <i class="bi {{ $v ? 'bi-check-square-fill text-success' : 'bi-square' }} me-1"></i>{{ $q['text'] }}
        </td></tr>
    @else
        <tr>
            <td style="width:45%;" class="text-muted">{{ $q['no'] }}. {{ $q['label'] }}</td>
            <td colspan="2">
                @if(is_array($v))
                    @foreach($v as $item)<span class="badge bg-primary-subtle text-primary border border-primary-subtle me-1 mb-1">{{ $item }}</span>@endforeach
                @elseif(filled($v))
                    {!! nl2br(e($q['type'] === 'date' ? \Carbon\Carbon::parse($v)->translatedFormat('d F Y') : $v)) !!}
                @else
                    <span class="text-muted">-</span>
                @endif
            </td>
        </tr>
    @endif
    @endforeach
</table>
@endforeach

<div class="small text-muted">
    Rata-rata penerapan: <strong>{{ $surveilans->rata_penerapan ?? '-' }}</strong> &middot;
    Rata-rata manfaat: <strong>{{ $surveilans->rata_manfaat ?? '-' }}</strong>
</div>
