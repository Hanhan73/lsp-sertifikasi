<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Formulir Surveilans - {{ $asesmen->full_name }}</title>
<style>
    /* DomPDF menerapkan margin @page ke elemen <html>: jangan reset margin html / "*" */
    @page { size: A4; margin: 1.8cm 2.2cm 1.8cm 2.2cm; }
    body { margin: 0; padding: 0; }
    div, p, table, th, td { margin: 0; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 8.8pt; line-height: 1.3; color: #000; }
    table { border-collapse: collapse; width: 100%; }
    .kop img { width: 100%; }
    .kop { border-bottom: 2pt solid #000; padding-bottom: 4pt; margin-bottom: 8pt; }
    .judul { text-align: center; font-weight: bold; font-size: 11.5pt; margin: 4pt 0 6pt; }
    .tujuan { text-align: justify; margin-bottom: 6pt; }
    .sec { font-weight: bold; font-size: 9.5pt; margin: 9pt 0 4pt; }
    .q { margin: 4pt 0 2pt; }
    .opsi td { padding: 1pt 10pt 1pt 0; vertical-align: top; }
    .box { font-size: 10pt; }
    .ident td { border: 0.6pt solid #000; padding: 3pt 5pt; vertical-align: top; }
    .ident td.lbl { width: 42%; }
    .likert th, .likert td { border: 0.6pt solid #000; padding: 2.5pt 4pt; vertical-align: middle; }
    .likert th { background: #e7e6e6; text-align: center; font-weight: bold; }
    .likert td.c { text-align: center; width: 22pt; }
    .likert td.no { text-align: center; width: 22pt; }
    .skala { font-size: 8pt; margin: 2pt 0 4pt; }
    .petunjuk { font-style: italic; margin-bottom: 3pt; }
    .para { border-bottom: 0.6pt dotted #000; min-height: 12pt; padding: 2pt 0; margin-bottom: 2pt; }
    .dots { letter-spacing: 1pt; }
    .ttd td { width: 50%; text-align: center; vertical-align: top; padding-top: 10pt; }
    .ttd img { height: 55pt; }
    .ttd .space { height: 60pt; }
    .nobreak { page-break-inside: avoid; }
</style>
</head>
<body>
@php
    $box     = fn(bool $on) => $on ? '☑' : '☐';
    $dots    = '................................................';
    $sections = collect($cfg['sections'])->keyBy('key');

    /** Render opsi dalam baris dengan kotak; dipecah per 3 agar muat. */
    $renderOpsi = function (array $q) use ($jawaban, $box) {
        $val   = $jawaban[$q['key']] ?? null;
        $rows  = array_chunk($q['options'], count($q['options']) > 4 ? 3 : 4);
        $html  = '<table class="opsi">';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $opt) {
                $on    = is_array($val) ? in_array($opt, $val, true) : $val === $opt;
                $html .= '<td><span class="box">' . $box($on) . '</span> ' . e($opt) . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</table>';
    };

    $renderLikert = function (array $q) use ($jawaban, $box, $cfg) {
        $val  = $jawaban[$q['key']] ?? [];
        $html = '<table class="likert nobreak"><tr><th style="width:22pt;">No.</th><th>PERNYATAAN</th>';
        foreach (array_keys($cfg['likert']) as $n) $html .= '<th style="width:22pt;">' . $n . '</th>';
        $html .= '</tr>';
        foreach ($q['statements'] as $i => $s) {
            $html .= '<tr><td class="no">' . ($i + 1) . '</td><td>' . e($s) . '</td>';
            foreach (array_keys($cfg['likert']) as $n) {
                $html .= '<td class="c box">' . $box((int) ($val[$i] ?? 0) === $n) . '</td>';
            }
            $html .= '</tr>';
        }
        $skala = collect($cfg['likert'])->map(fn($l, $n) => "{$n} = {$l}")->implode('; ');
        return $html . '</table><div class="skala">Skala: ' . e($skala) . '.</div>';
    };

    $renderPara = function (?string $text) use ($dots) {
        if (filled($text)) return '<div class="para">' . nl2br(e($text)) . '</div>';
        return '<div class="dots">' . str_repeat('.', 140) . '</div><div class="dots">' . str_repeat('.', 140) . '</div>';
    };
@endphp

@if($kopSrc)
<div class="kop"><img src="{{ $kopSrc }}" alt="Kop LSP KAP"></div>
@endif

<div class="judul">{{ $cfg['judul'] }}</div>
<div class="tujuan"><strong>Tujuan:</strong> {{ $cfg['tujuan'] }}</div>

@foreach($cfg['sections'] as $section)
    <div class="sec">{{ $section['title'] }}</div>

    @if($section['key'] === 'identitas')
    <table class="ident">
        @foreach($section['questions'] as $q)
        @php
            $v = $jawaban[$q['key']] ?? null;
            if ($q['type'] === 'date' && $v) { $v = \Carbon\Carbon::parse($v)->translatedFormat('d F Y'); }
        @endphp
        <tr>
            <td class="lbl">{{ $q['no'] }}. {{ $q['label'] }}</td>
            <td>{!! filled($v) ? e($v) : '<span class="dots">' . str_repeat('.', 70) . '</span>' !!}</td>
        </tr>
        @endforeach
    </table>

    @else
        @foreach($section['questions'] as $q)
            @if($q['type'] === 'likert')
                <div class="petunjuk">{{ $cfg['petunjuk_likert'] }}</div>
                {!! $renderLikert($q) !!}
            @elseif(in_array($q['type'], ['radio', 'checkbox']))
                <div class="nobreak">
                    <div class="q">{{ $q['no'] }}. {{ $q['label'] }}</div>
                    {!! $renderOpsi($q) !!}
                </div>
            @elseif($q['type'] === 'textarea')
                <div class="nobreak">
                    <div class="q">{{ $q['no'] }}. {{ $q['label'] }}</div>
                    {!! $renderPara($jawaban[$q['key']] ?? null) !!}
                </div>
            @elseif($q['type'] === 'agree')
                <div class="nobreak">
                    <div class="q">{{ $q['text'] }}</div>
                    <div><span class="box">{{ $box((bool) ($jawaban[$q['key']] ?? false)) }}</span> {{ $q['label'] }}</div>
                </div>
            @endif
        @endforeach
    @endif
@endforeach

<table class="ttd nobreak">
    <tr>
        <td>
            Pemegang Sertifikat,
            @if($ttdSrc)
                <div><img src="{{ $ttdSrc }}" alt="TTD"></div>
            @else
                <div class="space"></div>
            @endif
            ({{ $jawaban['nama'] ?? $asesmen->full_name ?? $dots }})
        </td>
        <td>
            Petugas Surveilans LSP KAP,
            @if($surveilans?->isVerified() && $surveilans->ttd_petugas_image)
                <div><img src="{{ $surveilans->ttd_petugas_image }}" alt="TTD Petugas"></div>
                ({{ $surveilans->petugas_surveilans }})
            @else
                <div class="space"></div>
                ({{ $dots }})
            @endif
        </td>
    </tr>
    @if($surveilans?->submitted_at)
    <tr>
        <td colspan="2" style="text-align:left; font-size:7.5pt; color:#555; padding-top:8pt;">
            Diisi pertama: {{ $surveilans->submitted_at->format('d/m/Y H:i') }}
            &nbsp;·&nbsp; Terakhir diubah: {{ $surveilans->updated_at->format('d/m/Y H:i') }}
            @if($surveilans->isVerified())
            &nbsp;·&nbsp; Diverifikasi LSP: {{ $surveilans->diverifikasi_at->format('d/m/Y H:i') }}
            @endif
        </td>
    </tr>
    @endif
</table>

</body>
</html>
