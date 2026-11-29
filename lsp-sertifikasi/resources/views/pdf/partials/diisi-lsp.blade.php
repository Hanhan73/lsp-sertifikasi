{{--
    Keterangan dokumen pra-asesmen yang diisi oleh LSP (batch pra-asesmen menyusul).
    Params: $doc (AplSatu|AplDua|FrAk01), $adaTtd (bool)
--}}
@if($doc?->diisi_oleh_lsp)
    @if($adaTtd)
    <div style="font-size:7pt; font-style:italic; color:#555;">Diisi oleh LSP</div>
    @else
    <div style="font-size:9pt; font-weight:bold; font-style:italic; color:#333; padding:6px 0;">
        Diisi oleh LSP
        @if($doc->submitted_at)
        <br><span style="font-weight:normal; font-size:8pt;">{{ $doc->submitted_at->translatedFormat('d-m-Y') }}</span>
        @endif
    </div>
    @endif
@endif
