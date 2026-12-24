@if($status === \App\Models\DokumenManajerMutu::STATUS_BERLAKU)
    <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Berlaku</span>
@elseif($status === \App\Models\DokumenManajerMutu::STATUS_TIDAK_BERLAKU)
    <span class="badge bg-secondary"><i class="bi bi-slash-circle me-1"></i>Tidak Berlaku</span>
@endif
