@extends('layouts.app')
@section('title', 'Ubah Data Asesi')
@section('page-title', 'Koreksi Data · Ubah data asesi')
@section('sidebar')
@include('admin.partials.sidebar')
@endsection

@php
    $a = $asesmen;
    $semua = \App\Services\DataAsesiForm::BAGIAN;
@endphp

@section('content')

<a href="{{ route('super-admin.koreksi.asesi', $a) }}" class="btn btn-sm btn-link px-0 mb-2">
    <i class="bi bi-arrow-left"></i> Kembali ke ringkasan asesi
</a>

<div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
    <div>
        <h5 class="mb-0">{{ $a->full_name ?? $a->user?->name }}</h5>
        <div class="text-muted small">{{ $a->user?->email }} · {{ $a->skema?->name ?? '-' }} · {{ $a->tuk?->name ?? '-' }}</div>
    </div>
    <span class="badge bg-{{ $a->status_badge }} align-self-start fs-6">{{ $a->status_label }}</span>
</div>

<div class="row g-3">
    <div class="col-lg-3">
        <div class="list-group shadow-sm small">
            @foreach($semua as $key => [$nama, $ikon])
            <a href="{{ route('super-admin.koreksi.data', [$a, $key]) }}"
               class="list-group-item list-group-item-action {{ $key === $bagian ? 'active' : '' }}" @if($key === $bagian) aria-current="page" @endif>
                <i class="bi {{ $ikon }} me-2"></i>{{ $nama }}
            </a>
            @endforeach
        </div>
    </div>

    <div class="col-lg-9">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-semibold">{{ $semua[$bagian][0] }}</div>
            <div class="card-body">
                @if($a->isDummy())
                    <div class="alert alert-info mb-0">Ini asesi simulasi. Gunakan halaman <a href="{{ route('admin.simulasi.index') }}">Akun Simulasi</a>.</div>
                @elseif(!$fields)
                    <p class="text-muted mb-0">Belum ada data {{ $semua[$bagian][0] }} untuk asesi ini. Data bisa diubah setelah asesi atau LSP mengisinya.</p>
                @else
                <form class="form-koreksi" data-judul="Ubah {{ $semua[$bagian][0] }}" novalidate
                      data-url-pratinjau="{{ route('super-admin.koreksi.data.pratinjau', [$a, $bagian]) }}"
                      data-url-simpan="{{ route('super-admin.koreksi.data.simpan', [$a, $bagian]) }}">
                    <input type="hidden" name="versi" value="{{ $versi }}">

                    @foreach(collect($fields)->groupBy(fn ($f) => $f['grup'] ?? '') as $grup => $isi)
                        @if($grup !== '')
                        <h6 class="border-top pt-3 mt-3 mb-2">{{ $grup }}</h6>
                        @endif
                        <div class="row g-3">
                            @foreach($isi as $f)
                            @include('super-admin.koreksi._field', ['f' => $f])
                            @endforeach
                        </div>
                    @endforeach

                    @if($bagian === 'biodata')
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="samakan" value="1" id="samakan" checked>
                        <label class="form-check-label" for="samakan">Samakan juga di akun dan dokumen asesi (APL-01, APL-02, FR.AK.01, FR.AK.04)</label>
                    </div>
                    @endif

                    <div class="border-top pt-3 mt-3">
                        <button class="btn btn-primary">Pratinjau perubahan</button>
                        <span class="text-muted small ms-2">Belum tersimpan sebelum Anda mengisi alasan.</span>
                    </div>
                </form>
                @endif
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
@include('super-admin.koreksi._js')
@endpush
