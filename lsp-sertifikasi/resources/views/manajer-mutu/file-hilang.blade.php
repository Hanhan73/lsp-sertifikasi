<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>File Tidak Ditemukan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
</head>
<body class="bg-light">
    <div class="container py-5 text-center" style="max-width:520px;">
        <i class="bi bi-file-earmark-x text-danger d-block mb-3" style="font-size:3.5rem;"></i>
        <h5 class="fw-bold mb-2">File dokumen tidak ditemukan</h5>
        <p class="text-muted mb-1">
            File untuk dokumen <strong>{{ $dokumen->nama_dokumen }}</strong> tidak ada di penyimpanan server.
        </p>
        <p class="text-muted small mb-4">Silakan edit dokumen ini dan unggah ulang filenya.</p>
        <a href="{{ \App\Models\DokumenManajerMutu::urlJenis($dokumen->jenis) }}" target="_top" class="btn btn-primary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke daftar dokumen
        </a>
    </div>
</body>
</html>
