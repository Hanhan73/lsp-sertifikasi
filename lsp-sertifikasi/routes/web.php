<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

// Auth & shared
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SignatureController;
use App\Http\Controllers\AsesorRekeningController;
use App\Http\Controllers\AsesorDocumentController;

// Admin
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\TukController as AdminTukController;
use App\Http\Controllers\Admin\SkemaController;
use App\Http\Controllers\Admin\AplController;
use App\Http\Controllers\Admin\AsesmenController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\AsesorAssignmentController;
use App\Http\Controllers\Admin\AdminAsesorController;
use App\Http\Controllers\Admin\AdminPraAsesmenController;
use App\Http\Controllers\Admin\AdminMandiriVerificationController;
use App\Http\Controllers\Admin\FrAk01Controller as FrAk01AdminController;
use App\Http\Controllers\Admin\FrAk04Controller as FrAk04AdminController;
use App\Http\Controllers\Admin\AdminScheduleController;
use App\Http\Controllers\Admin\AdminRejectController;
use App\Http\Controllers\Admin\SuratController;
use App\Http\Controllers\Admin\AdminSkUjikomController;
use App\Http\Controllers\Admin\AdminBeritaAcaraController;
use App\Http\Controllers\Admin\AdminDummyAccountController;
use App\Http\Controllers\Admin\SertifikatDistribusiController;
use App\Http\Controllers\Admin\ArsipSertifikatController;
use App\Http\Controllers\Admin\RekapAsesiController;
use App\Http\Controllers\Admin\RekapBatchController;

// Asesi
use App\Http\Controllers\Asesi\AsesiController;
use App\Http\Controllers\Asesi\FrAk01Controller as FrAk01AsesiController;
use App\Http\Controllers\Asesi\FrAk04Controller as FrAk04AsesiController;
use App\Http\Controllers\Asesi\SoalAsesiController;

// TUK
use App\Http\Controllers\Tuk\TukController;
use App\Http\Controllers\Tuk\TukVerificationController;
use App\Http\Controllers\Tuk\TukAngsuranController;

// Asesor
use App\Http\Controllers\Asesor\AsesorController;
use App\Http\Controllers\Asesor\BiayaOperasionalAsesorController;
use App\Http\Controllers\Asesor\FrAk01Controller;
use App\Http\Controllers\Asesor\FrAk04Controller as FrAk04AsesorController;
use App\Http\Controllers\Asesor\HasilPenilaianController;
use App\Http\Controllers\Asesor\HonorController;

// Direktur
use App\Http\Controllers\Direktur\DirekturScheduleController;
use App\Http\Controllers\Direktur\DirekturDashboardController;
use App\Http\Controllers\Direktur\DirekturSkUjikomController;
use App\Http\Controllers\Direktur\DirekturKeuanganController;

// Manajer Sertifikasi
use App\Http\Controllers\ManajerSertifikasi\DashboardController as ManajerDashboardController;
use App\Http\Controllers\ManajerSertifikasi\DistribusiSoalController;
use App\Http\Controllers\ManajerSertifikasi\SkUjikomController;
use App\Http\Controllers\ManajerSertifikasi\HasilAsesmenController;

// Manajer Mutu
use App\Http\Controllers\ManajerMutu\DashboardController as ManajerMutuDashboardController;
use App\Http\Controllers\ManajerMutu\DokumenController as ManajerMutuDokumenController;
use App\Http\Controllers\ManajerMutu\AuditMutuController as ManajerMutuAuditController;
use App\Http\Controllers\ManajerMutu\KategoriController as ManajerMutuKategoriController;
use App\Http\Controllers\ManajerMutu\SurveilansController as ManajerMutuSurveilansController;
use App\Models\DokumenManajerMutu;

// Bendahara
use App\Http\Controllers\Bendahara\BendaharaController;
use App\Http\Controllers\Bendahara\HonorAsesorController;
use App\Http\Controllers\Bendahara\BiayaOperasionalController;
use App\Http\Controllers\Bendahara\RekapPendapatanController;
use App\Http\Controllers\Bendahara\LaporanKeuanganController;
use App\Http\Controllers\Bendahara\ChartOfAccountController;
use App\Http\Controllers\Bendahara\TarifHonorController;
use App\Http\Controllers\Bendahara\PendapatanLuarController;
use App\Http\Controllers\Bendahara\OtherReceivableController;

/*
|--------------------------------------------------------------------------
| Public
|--------------------------------------------------------------------------
*/

Route::get('/', fn() => view('welcome'))->name('home');




/*
|--------------------------------------------------------------------------
| Auth
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {
    Route::get('/login',    [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login',   [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

Route::get('/forgot-password',        [AuthController::class, 'showForgotPassword'])->name('password.request');
Route::post('/forgot-password',       [AuthController::class, 'sendResetLink'])->name('password.email');
Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])
    ->name('password.reset')
    ->where('token', '.*');
Route::post('/reset-password',        [AuthController::class, 'resetPassword'])->name('password.update');

/*
|--------------------------------------------------------------------------
| Profile & Email Verification (semua role)
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {

    // Profile
    Route::get('/profile',         [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile/info',    [ProfileController::class, 'updateInfo'])->name('profile.update-info');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.update-password');
    Route::post('/profile/photo',  [ProfileController::class, 'uploadPhoto'])->name('profile.upload-photo');
    Route::delete('/profile/photo', [ProfileController::class, 'deletePhoto'])->name('profile.delete-photo');

    // Email verification notice
    Route::get('/email/verify', function () {
        $user = auth()->user();

        if ($user->hasVerifiedEmail()) {
            return $user->isAsesi()
                ? ($user->isFirstLogin()
                    ? redirect()->route('asesi.first-login')
                    : redirect()->route('asesi.dashboard')->with('info', 'Email sudah terverifikasi.'))
                : redirect()->route('home');
        }

        return view('auth.verify-email');
    })->name('verification.notice');

    // Resend verification email
    Route::post('/email/verification-notification', function (Request $request) {
        if ($request->user()->hasVerifiedEmail()) {
            return back()->with('info', 'Email sudah terverifikasi.');
        }

        $request->user()->sendEmailVerificationNotification();
        return back()->with('resent', true);
    })->middleware('throttle:6,1')->name('verification.send');

    // Verify email link
    Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
        // Validasi manual — menggantikan authorize() yang bermasalah
        if ((string) $request->user()->getKey() !== (string) $request->route('id')) {
            abort(403, 'Unauthorized verification attempt.');
        }

        if (sha1($request->user()->getEmailForVerification()) !== (string) $request->route('hash')) {
            abort(403, 'Invalid verification hash.');
        }

        if (!$request->user()->hasVerifiedEmail()) {
            $request->user()->markEmailAsVerified();
            event(new \Illuminate\Auth\Events\Verified($request->user()));
        }

        Log::info('[EMAIL-VERIFY] Verified: ' . $request->user()->email);

        $user = $request->user();

        if ($user->isAsesi()) {
            return $user->isFirstLogin()
                ? redirect()->route('asesi.first-login')->with('success', 'Email terverifikasi! Silakan ganti password.')
                : redirect()->route('asesi.dashboard')->with('verified', true);
        }

        return redirect()->route('home')->with('success', 'Email berhasil diverifikasi!');
    })->middleware('signed')->name('verification.verify');

    Route::post('/user/signature', [SignatureController::class, 'store'])
        ->name('user.signature.store');

    Route::delete('/user/signature', [SignatureController::class, 'destroy'])
        ->name('user.signature.destroy');

    Route::post('/impersonate/stop', [App\Http\Controllers\Admin\AsesmenController::class, 'stopImpersonate'])
        ->name('admin.asesi.impersonate.stop');
});

/*
|--------------------------------------------------------------------------
| Payment — Midtrans webhook (public) + authenticated actions
|--------------------------------------------------------------------------
*/

Route::post('/payment/notification', [PaymentController::class, 'handleNotification'])
    ->name('payment.notification');

Route::middleware('auth')->prefix('payment')->name('payment.')->group(function () {
    Route::get('/{asesmen}',             [\App\Http\Controllers\PaymentController::class, 'show'])->name('show');
    Route::post('/{asesmen}/upload-bukti', [\App\Http\Controllers\PaymentController::class, 'uploadBukti'])->name('upload-bukti');
    Route::get('/status',                [\App\Http\Controllers\PaymentController::class, 'status'])->name('status');
    Route::get('/bukti/{payment}/download', [\App\Http\Controllers\PaymentController::class, 'downloadBukti'])->name('download-bukti');
});

/*
|--------------------------------------------------------------------------
| Admin
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {

    // ── Dashboard ──────────────────────────────────────────────────────────
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');

    // ── Laporan ────────────────────────────────────────────────────────────
    Route::get('/reports',         [AdminController::class, 'reports'])->name('reports');
    Route::post('/reports/export', [AdminController::class, 'exportReport'])->name('reports.export');

    // ── Rekap Asesi (statis /export sebelum index) ─────────────────────────
    Route::get('/rekap-asesi/export', [RekapAsesiController::class, 'export'])->name('rekap-asesi.export');
    Route::get('/rekap-asesi/detail', [RekapAsesiController::class, 'detail'])->name('rekap-asesi.detail');
    Route::get('/rekap-asesi',        [RekapAsesiController::class, 'index'])->name('rekap-asesi.index');

    // ── Rekap Per Batch (statis /export sebelum index) ─────────────────────
    Route::get('/rekap-batch/export', [RekapBatchController::class, 'export'])->name('rekap-batch.export');
    Route::get('/rekap-batch/detail', [RekapBatchController::class, 'detail'])->name('rekap-batch.detail');
    Route::get('/rekap-batch',        [RekapBatchController::class, 'index'])->name('rekap-batch.index');

    // ── TUK ────────────────────────────────────────────────────────────────
    Route::prefix('tuks')->name('tuks.')->group(function () {
        Route::get('/',             [AdminTukController::class, 'index'])->name('index');
        Route::get('/create',       [AdminTukController::class, 'create'])->name('create');
        Route::post('/',            [AdminTukController::class, 'store'])->name('store');
        Route::get('/{tuk}/detail', [AdminTukController::class, 'show'])->name('detail');  // AJAX modal
        Route::get('/{tuk}/edit',   [AdminTukController::class, 'edit'])->name('edit');
        Route::put('/{tuk}',        [AdminTukController::class, 'update'])->name('update');
        Route::delete('/{tuk}',     [AdminTukController::class, 'destroy'])->name('destroy');
    });
    Route::get('/tuks', [AdminTukController::class, 'index'])->name('tuks'); // alias lama

    // ── Skema ──────────────────────────────────────────────────────────────
    Route::prefix('skemas')->name('skemas.')->group(function () {

        Route::get('/',                    [SkemaController::class, 'index'])->name('index');
        Route::get('/create',              [SkemaController::class, 'create'])->name('create');
        Route::post('/',                   [SkemaController::class, 'store'])->name('store');
        Route::get('/{skema}',             [SkemaController::class, 'show'])->name('show');
        Route::get('/{skema}/edit',        [SkemaController::class, 'edit'])->name('edit');
        Route::put('/{skema}',             [SkemaController::class, 'update'])->name('update');
        Route::delete('/{skema}',          [SkemaController::class, 'destroy'])->name('destroy');
        Route::post('/{skema}/import-muk', [SkemaController::class, 'importMuk'])->name('import-muk');
    });
    Route::get('/skemas', [SkemaController::class, 'index'])->name('skemas'); // alias lama

    // Skema sub-resources — AJAX
    Route::post('/skemas/{skema}/units',   [SkemaController::class, 'storeUnit'])->name('skemas.units.store');
    Route::put('/units/{unit}',            [SkemaController::class, 'updateUnit'])->name('skemas.units.update');
    Route::delete('/units/{unit}',         [SkemaController::class, 'destroyUnit'])->name('skemas.units.destroy');
    Route::post('/units/{unit}/elemens',   [SkemaController::class, 'storeElemen'])->name('skemas.elemens.store');
    Route::put('/elemens/{elemen}',        [SkemaController::class, 'updateElemen'])->name('skemas.elemens.update');
    Route::delete('/elemens/{elemen}',     [SkemaController::class, 'destroyElemen'])->name('skemas.elemens.destroy');
    Route::post('/elemens/{elemen}/kuks',  [SkemaController::class, 'storeKuk'])->name('skemas.kuks.store');
    Route::put('/kuks/{kuk}',             [SkemaController::class, 'updateKuk'])->name('skemas.kuks.update');
    Route::delete('/kuks/{kuk}',          [SkemaController::class, 'destroyKuk'])->name('skemas.kuks.destroy');

    // ── Asesor (master data) ───────────────────────────────────────────────
    Route::prefix('asesors')->name('asesors.')->group(function () {
        Route::get('/export', [AdminAsesorController::class, 'export'])
            ->name('export');
        Route::get('/',              [AdminAsesorController::class, 'index'])->name('index');
        Route::get('/create',        [AdminAsesorController::class, 'create'])->name('create');
        Route::post('/',             [AdminAsesorController::class, 'store'])->name('store');
        Route::post('/import',       [AdminAsesorController::class, 'import'])->name('import');
        Route::get('/{asesor}',      [AdminAsesorController::class, 'show'])->name('show');
        Route::get('/{asesor}/edit', [AdminAsesorController::class, 'edit'])->name('edit');
        Route::put('/{asesor}',      [AdminAsesorController::class, 'update'])->name('update');
        Route::delete('/{asesor}',   [AdminAsesorController::class, 'destroy'])->name('destroy');
        Route::post('/{asesor}/buat-akun', [AdminAsesorController::class, 'buatAkun'])->name('buat-akun');
        Route::get('/{asesor}/sk/download', [AdminAsesorController::class, 'downloadSk'])->name('sk.download');
        Route::post('/{asesor}/documents', [AsesorDocumentController::class, 'storeAdmin'])
            ->name('documents.store');
        Route::get('/{asesor}/documents/{document}/download', [AsesorDocumentController::class, 'downloadAdmin'])
            ->name('documents.download');
        Route::delete('/{asesor}/documents/{document}', [AsesorDocumentController::class, 'destroyAdmin'])
            ->name('documents.destroy');
        Route::post('/{asesor}/reset-password', [AdminAsesorController::class, 'resetPassword'])
            ->name('reset-password');
    });

    // ── Verifikasi kolektif & mandiri ──────────────────────────────────────
    Route::prefix('praasesmen')->name('praasesmen.')->group(function () {
        Route::get('/',                   [AdminPraAsesmenController::class, 'index'])->name('index');
        Route::get('/{asesmen}',          [AdminPraAsesmenController::class, 'show'])->name('show');
        Route::post('/{asesmen}',         [AdminPraAsesmenController::class, 'process'])->name('process');
        Route::get('/batch/{batchId}',    [AdminPraAsesmenController::class, 'showBatch'])->name('batch.show');
        Route::post('/batch/process',     [AdminPraAsesmenController::class, 'processBatch'])->name('batch.process');
        Route::post('/batch',             [AdminPraAsesmenController::class, 'processBatchFee'])->name('batch');
    });
    Route::get('/praasesmen', [AdminPraAsesmenController::class, 'index'])->name('praasesmen.index'); // alias lama

    Route::prefix('mandiri')->name('mandiri.')->group(function () {
        Route::get('/verifications',       [AdminMandiriVerificationController::class, 'index'])->name('verifications');
        Route::get('/verify/{asesmen}',    [AdminMandiriVerificationController::class, 'show'])->name('verify');
        Route::post('/verify/{asesmen}',   [AdminMandiriVerificationController::class, 'process'])->name('verify.process');
        Route::get('/assignment',          [AdminMandiriVerificationController::class, 'assignmentIndex'])->name('assignment');
        Route::post('/assign/{asesmen}',   [AdminMandiriVerificationController::class, 'assignToTuk'])->name('assign');
        Route::get('/tuk/{tuk}/schedules/{skemaId}', [AdminMandiriVerificationController::class, 'getTukSchedules'])->name('tuk.schedules');
    });

    // ── Penugasan Asesor ───────────────────────────────────────────────────
    Route::get('/asesor-assignments', [AsesorAssignmentController::class, 'index'])->name('asesor-assignments.index');

    Route::prefix('schedules')->name('schedules.')->group(function () {
        Route::get('/',                               [AdminScheduleController::class, 'index'])->name('index');
        Route::get('/create',                         [AdminScheduleController::class, 'create'])->name('create');
        Route::post('/',                              [AdminScheduleController::class, 'store'])->name('store');
        Route::get('/{schedule}/sk/download', [AdminScheduleController::class, 'downloadSk'])->name('sk.download');
        Route::get('/{schedule}',                     [AdminScheduleController::class, 'show'])->name('show');
        Route::get('/{schedule}/edit',                [AdminScheduleController::class, 'edit'])->name('edit');
        Route::put('/{schedule}',                     [AdminScheduleController::class, 'update'])->name('update');
        Route::delete('/{schedule}',                  [AdminScheduleController::class, 'destroy'])->name('destroy');
        Route::post('/{schedule}/asesi/{asesmen}/keluarkan', [AdminScheduleController::class, 'keluarkanAsesi'])
            ->name('keluarkan-asesi');
        Route::get('/{schedule}/available-asesors',   [AdminScheduleController::class, 'availableAsesors'])->name('available-asesors');
        // Assign asesor tetap pakai AsesorAssignmentController
        Route::post('/{schedule}/assign-asesor',      [AsesorAssignmentController::class, 'assign'])->name('assign-asesor');
        Route::post('/{schedule}/unassign-asesor',    [AsesorAssignmentController::class, 'unassign'])->name('unassign-asesor');
        Route::get('/{schedule}/assignment-history',  [AsesorAssignmentController::class, 'history'])->name('assignment-history');
        // Dokumen asesmen
        Route::get('/{schedule}/daftar-hadir',      [AdminScheduleController::class, 'daftarHadir'])->name('daftar-hadir');
        Route::get('/{schedule}/berita-acara/pdf',  [AdminScheduleController::class, 'beritaAcaraPdf'])->name('berita-acara.pdf');
        Route::get('/{schedule}/berita-acara/file', [AdminScheduleController::class, 'beritaAcaraFile'])->name('berita-acara.file');
        Route::get('/{schedule}/foto/{slot}',       [AdminScheduleController::class, 'foto'])
            ->whereIn('slot', ['1', '2'])->name('foto');
    });

    // ── Proses Asesmen — Dokumen APL ──────────────────────────────────────
    Route::get('/apl', [AplController::class, 'index'])->name('apl.index');

    // APL-01
    Route::prefix('apl01')->name('apl01.')->group(function () {
        Route::get('/{aplsatu}',        [AplController::class, 'showApl01'])->name('show');
        Route::post('/{aplsatu}/verify', [AplController::class, 'verifyApl01'])->name('verify');
        Route::post('/{aplsatu}/return', [AplController::class, 'returnApl01'])->name('return');
        Route::get('/{aplsatu}/pdf',    [AplController::class, 'pdfApl01'])->name('pdf');
        Route::post('/{aplsatu}/reject', [AdminRejectController::class, 'rejectApl01'])->name('apl01.reject');
        Route::post('/{aplsatu}/gdrive', [AplController::class, 'updateGdriveLink'])->name('gdrive');
    });
    Route::get('/apl', [AplController::class, 'index'])->name('apl01.index'); // alias lama

    // APL-01 bukti
    Route::prefix('apl01-bukti')->name('apl01.bukti.')->group(function () {
        Route::post('/{bukti}/status', [AplController::class, 'updateBuktiStatus'])->name('status');
        Route::post('/{bukti}/upload', [AplController::class, 'uploadBukti'])->name('upload');
    });

    // APL-02
    Route::prefix('apl02')->name('apl02.')->group(function () {
        Route::get('/{apldua}/pdf', [AplController::class, 'pdfApl02'])->name('pdf');
    });

    // FR.AK.01
    Route::prefix('frak01')->name('frak01.')->group(function () {
        Route::get('/{frak01}/pdf',    [FrAk01AdminController::class, 'adminPdf'])->name('pdf');
    });

    // FR.AK.04
    Route::prefix('frak04')->name('frak04.')->group(function () {
        Route::get('/{frak04}/pdf', [FrAk04AdminController::class, 'adminPdf'])->name('pdf');
    });

    // Surveilans Pemegang Sertifikat — route statis (export) di atas route {asesmen}
    Route::prefix('surveilans')->name('surveilans.')->controller(\App\Http\Controllers\Admin\SurveilansController::class)->group(function () {
        Route::get('/batch/{batchId}/export',   'exportBatch')->name('export.batch');
        Route::get('/mandiri/{tukId}/export',   'exportMandiri')->name('export.mandiri');
        Route::get('/{asesmen}',                'detail')->name('detail');
        Route::post('/{asesmen}/verifikasi',    'verifikasi')->name('verifikasi');
        Route::get('/{asesmen}/pdf',            'pdf')->name('pdf');
    });

    // ── Semua Asesi ────────────────────────────────────────────────────────
    Route::prefix('asesi')->name('asesi.')->group(function () {
        Route::get('/',                            [AsesmenController::class, 'index'])->name('index');
        Route::get('/batch/{batchId}',             [AsesmenController::class, 'batchShow'])->name('batch.show');
        Route::get('/batch/{batchId}/export-blanko', [AsesmenController::class, 'exportBatchBlanko'])
            ->name('batch.export-blanko');
        Route::get('/batch/{batchId}/export',      [AsesmenController::class, 'exportBatchBiodata'])->name('batch.export');
        Route::patch('/batch/{batchId}/rename',    [AsesmenController::class, 'renameBatch'])->name('batch.rename');
        Route::patch('/batch/{batchId}/change-skema', [AsesmenController::class, 'changeBatchSkema'])->name('batch.change-skema');
        Route::patch('/batch/{batchId}/pra-asesmen-menyusul', [AsesmenController::class, 'togglePraAsesmenMenyusul'])->name('batch.toggle-menyusul');
        Route::get('/export', [AsesmenController::class, 'exportAllBiodata'])->name('export');
        Route::get('/{asesmen}',                   [AsesmenController::class, 'show'])->name('show');
        Route::get('/{asesmen}/detail',            [AsesmenController::class, 'detail'])->name('detail');

        Route::post('/{asesmen}/verify-biodata',  [AdminRejectController::class, 'verifyBiodata'])->name('verify-biodata');
        Route::post('/{asesmen}/reject-biodata',  [AdminRejectController::class, 'rejectBiodata'])->name('reject-biodata');
        Route::post('/{asesmen}/approve-biodata', [AdminRejectController::class, 'approveBiodata'])->name('approve-biodata');

        Route::post('/{asesmen}/update-email', [AsesmenController::class, 'updateEmail'])->name('update-email');
        Route::delete('/{asesmen}/hapus-mandiri', [AsesmenController::class, 'destroyMandiri'])->name('asesi.destroy-mandiri');
        Route::post('/{asesmen}/request-hapus', [AdminMandiriVerificationController::class, 'requestHapus'])->name('request-hapus');
        Route::post('/{asesmen}/reset-password', [AsesmenController::class, 'resetPasswordAsesi'])->name('reset-password');
        Route::post('/{asesmen}/impersonate',     [AsesmenController::class, 'impersonate'])->name('impersonate');
        Route::post('/impersonate/stop', [App\Http\Controllers\Admin\AsesmenController::class, 'stopImpersonate'])
            ->name('admin.asesi.impersonate.stop');

        Route::get('/mandiri-per-tuk/{tukId}', [AsesmenController::class, 'mandiriPerTuk'])
            ->name('mandiri-per-tuk');

        Route::get('/mandiri-per-tuk/{tukId}/export-blanko', [AsesmenController::class, 'exportMandiriPerTukBlanko'])
            ->name('mandiri-per-tuk.export-blanko');
        Route::get('/tuk/{tuk}/batches', [AsesmenController::class, 'tukBatches'])
            ->name('tuk.batches');
    });
    Route::get('/asesi', [AsesmenController::class, 'index'])->name('asesi'); // alias lama

    // ── Pra-asesmen menyusul: pengisian dokumen oleh LSP ───────────────────
    Route::prefix('pra-asesmen-menyusul')->name('pra-asesmen-menyusul.')
        ->controller(\App\Http\Controllers\Admin\PraAsesmenMenyusulController::class)
        ->group(function () {
            Route::get('/batch/{batchId}/template', 'downloadTemplate')->name('template');
            Route::post('/batch/{batchId}/preview', 'previewImport')->name('preview');
            Route::post('/batch/{batchId}/confirm', 'confirmImport')->name('confirm');
            Route::get('/asesi/{asesmen}', 'form')->name('form');
            Route::post('/asesi/{asesmen}/apl01', 'saveApl01')->name('apl01');
            Route::post('/asesi/{asesmen}/bukti', 'saveBukti')->name('bukti');
            Route::post('/asesi/{asesmen}/apl02', 'saveApl02')->name('apl02');
            Route::post('/asesi/{asesmen}/frak01', 'saveFrAk01')->name('frak01');
            Route::post('/asesi/{asesmen}/ttd', 'uploadSignature')->name('ttd');
        });

    // Alias lama — AJAX detail dari dashboard
    Route::get('/asesmens/{asesmen}/detail', [AsesmenController::class, 'detail'])->name('asesmens.detail');
    Route::get('/admin/asesi/{asesmen}', [AsesmenController::class, 'show'])
        ->name('admin.asesi.show');
    // ── Input Hasil Asesmen ────────────────────────────────────────────────
    Route::get('/assessments',            [AsesmenController::class, 'assessments'])->name('assessments');
    Route::post('/assessments/{asesmen}', [AsesmenController::class, 'inputHasil'])->name('assessments.input');

    Route::prefix('payments')->name('payments.')->group(function () {
        Route::get('/',                  [AdminPaymentController::class, 'index'])->name('index');
        Route::post('/{payment}/verify', [AdminPaymentController::class, 'verify'])->name('verify');
        Route::get('/bukti/{payment}',   [AdminPaymentController::class, 'downloadBukti'])->name('bukti');
        Route::get('/{payment}/detail',  [AdminPaymentController::class, 'detail'])->name('detail');   // bisa hapus nanti
        Route::get('/{payment}',         [AdminPaymentController::class, 'show'])->name('show');
    });

    // ── Persuratan ─────────────────────────────────────────────────────────────
    Route::prefix('surat')->name('surat.')->group(function () {
        // Surat Masuk
        Route::prefix('masuk')->name('masuk.')->group(function () {
            Route::get('/',                         [SuratController::class, 'masukIndex'])->name('index');
            Route::get('/create',                   [SuratController::class, 'masukCreate'])->name('create');
            Route::post('/',                        [SuratController::class, 'masukStore'])->name('store');
            Route::get('/rekap/export',       [SuratController::class, 'masukRekapExport'])->name('rekap.export');
            Route::get('/rekap/export-bulan', [SuratController::class, 'masukRekapExportBulan'])->name('rekap.export-bulan');
            Route::get('/{suratMasuk}/edit',        [SuratController::class, 'masukEdit'])->name('edit');
            Route::put('/{suratMasuk}',             [SuratController::class, 'masukUpdate'])->name('update');
            Route::delete('/{suratMasuk}',          [SuratController::class, 'masukDestroy'])->name('destroy');
            Route::get('/{suratMasuk}/download',    [SuratController::class, 'masukDownload'])->name('download');
            Route::get('/{suratMasuk}/preview', [SuratController::class, 'masukPreview'])->name('preview');
        });

        // Surat Keluar
        Route::prefix('keluar')->name('keluar.')->group(function () {
            Route::get('/',                         [SuratController::class, 'keluarIndex'])->name('index');
            Route::get('/create',                   [SuratController::class, 'keluarCreate'])->name('create');
            Route::post('/',                        [SuratController::class, 'keluarStore'])->name('store');
            Route::get('/rekap/export',       [SuratController::class, 'keluarRekapExport'])->name('rekap.export');
            Route::get('/rekap/export-bulan', [SuratController::class, 'keluarRekapExportBulan'])->name('rekap.export-bulan');
            Route::get('/{suratKeluar}/edit',       [SuratController::class, 'keluarEdit'])->name('edit');
            Route::put('/{suratKeluar}',            [SuratController::class, 'keluarUpdate'])->name('update');
            Route::delete('/{suratKeluar}',         [SuratController::class, 'keluarDestroy'])->name('destroy');
            Route::get('/{suratKeluar}/download',   [SuratController::class, 'keluarDownload'])->name('download');
            Route::get('/{suratKeluar}/preview', [SuratController::class, 'keluarPreview'])->name('preview');
        });
    });

    Route::prefix('invoice-kolektif')->name('invoice-kolektif.')->group(function () {
        Route::get('/',                                  [\App\Http\Controllers\Admin\AdminInvoiceKolektifController::class, 'index'])->name('index');
        Route::get('/{invoice}',                         [\App\Http\Controllers\Admin\AdminInvoiceKolektifController::class, 'show'])->name('show');
        Route::post('/angsuran/{payment}/upload-bukti',  [\App\Http\Controllers\Admin\AdminInvoiceKolektifController::class, 'uploadBukti'])->name('upload-bukti');
        Route::get('/bukti/{payment}',                   [\App\Http\Controllers\Admin\AdminInvoiceKolektifController::class, 'downloadBukti'])->name('bukti');
        Route::get('/{invoice}/pdf',                     [\App\Http\Controllers\Admin\AdminInvoiceKolektifController::class, 'pdf'])->name('pdf');
    });

    Route::prefix('sk-ujikom')->name('sk-ujikom.')->group(function () {
        Route::get('/',                        [AdminSkUjikomController::class, 'index'])->name('index');
        Route::get('/create/{batchId}',        [AdminSkUjikomController::class, 'create'])->name('create');
        Route::post('/',                       [AdminSkUjikomController::class, 'store'])->name('store');
        Route::get('/{skUjikom}',              [AdminSkUjikomController::class, 'show'])->name('show');
        Route::get('/{skUjikom}/download',     [AdminSkUjikomController::class, 'download'])->name('download');
        Route::post('/{skUjikom}/regenerate',  [AdminSkUjikomController::class, 'regenerate'])->name('regenerate');
    });

    Route::prefix('berita-acara')->name('berita-acara.')->group(function () {
        Route::get('/',                                     [AdminBeritaAcaraController::class, 'index'])->name('index');
        Route::get('/batch/{batchId}/download',             [AdminBeritaAcaraController::class, 'downloadBatch'])->name('batch.download');
        Route::get('/mandiri',                              [AdminBeritaAcaraController::class, 'indexMandiri'])->name('mandiri.index');
        Route::get('/mandiri/{asesmen}/download',           [AdminBeritaAcaraController::class, 'downloadMandiri'])->name('mandiri.download');
    });

    Route::get('sertifikat-distribusi', [SertifikatDistribusiController::class, 'index'])
        ->name('sertifikat-distribusi.index');
    Route::post('sertifikat-distribusi/batch/{batchId}', [SertifikatDistribusiController::class, 'distributeBatch'])
        ->name('sertifikat-distribusi.batch');
    Route::post('sertifikat-distribusi/asesi/{asesmen}', [SertifikatDistribusiController::class, 'distributeIndividual'])
        ->name('sertifikat-distribusi.individual');
    Route::get('sertifikat-distribusi/batch/{batchId}/detail', [SertifikatDistribusiController::class, 'batchDetail'])
        ->name('sertifikat-distribusi.batch.detail');

    Route::get('arsip-sertifikat', [ArsipSertifikatController::class, 'index'])
        ->name('arsip-sertifikat.index');
    Route::get('arsip-sertifikat/batch/{batchId}/detail', [ArsipSertifikatController::class, 'batchDetail'])
        ->name('arsip-sertifikat.batch.detail');
    Route::get('arsip-sertifikat/asesi/{asesmen}/download', [ArsipSertifikatController::class, 'download'])
        ->name('arsip-sertifikat.download');
    Route::get('arsip-sertifikat/batch/{batchId}/download-zip', [ArsipSertifikatController::class, 'downloadBatchZip'])
        ->name('arsip-sertifikat.batch.download-zip');

    Route::post('dummy-accounts/reset', [AdminDummyAccountController::class, 'reset'])
        ->name('dummy-accounts.reset');
    Route::post('dummy-accounts/simulasi', [AdminDummyAccountController::class, 'createSimulasi'])
        ->name('dummy-accounts.simulasi');

    // Akun simulasi (dummy): monitoring, lompat tahap, login sebagai
    Route::prefix('simulasi')->name('simulasi.')->controller(\App\Http\Controllers\Admin\SimulasiController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/lompat', 'lompat')->name('lompat');
        Route::post('/jadwal/{schedule}/setujui', 'setujuiJadwal')->name('jadwal.setujui');
    });
    Route::post('simulasi/{user}/login', [\App\Http\Controllers\Admin\ImpersonateController::class, 'start'])
        ->name('simulasi.impersonate');

});

/*
|--------------------------------------------------------------------------
| SUPER ADMIN — akun admin bertanda is_super_admin
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:admin', 'super.admin'])->prefix('super-admin')->name('super-admin.')->group(function () {
    Route::controller(\App\Http\Controllers\SuperAdmin\AkunController::class)->prefix('akun')->name('akun.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{user}', 'update')->name('update');
        Route::post('/{user}/reset-password', 'resetPassword')->name('reset-password');
        Route::post('/{user}/toggle-active', 'toggleActive')->name('toggle-active');
        Route::post('/{user}/login', 'impersonate')->name('impersonate');
    });
    Route::get('/audit', [\App\Http\Controllers\SuperAdmin\AuditLogController::class, 'index'])->name('audit.index');
    Route::controller(\App\Http\Controllers\SuperAdmin\KoreksiDataController::class)->prefix('koreksi')->name('koreksi.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/asesi/{asesmen}', 'asesi')->name('asesi');
        Route::get('/asesi/{asesmen}/data/{bagian?}', 'data')->name('data');
        Route::post('/asesi/{asesmen}/data/{bagian}/pratinjau', 'dataPratinjau')->name('data.pratinjau');
        Route::post('/asesi/{asesmen}/data/{bagian}', 'dataSimpan')->name('data.simpan');
        Route::get('/jadwal/{schedule}', 'jadwal')->name('jadwal');
        Route::get('/batch/{batchId}', 'batch')->name('batch');
        Route::post('/pratinjau', 'pratinjau')->name('pratinjau');
        Route::post('/jalankan', 'jalankan')->name('jalankan');
    });
});

/*
|--------------------------------------------------------------------------
| Asesi
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:asesi'])->prefix('asesi')->name('asesi.')->group(function () {

    Route::get('/first-login',  [AsesiController::class, 'showFirstLogin'])->name('first-login');
    Route::post('/first-login', [AsesiController::class, 'updateFirstPassword'])->name('first-login.update');

    Route::middleware(['verified', 'check.first.login'])->group(function () {

        Route::get('/dashboard',  [AsesiController::class, 'dashboard'])->name('dashboard');
        Route::get('/batch-info', [AsesiController::class, 'batchInfo'])->name('batch-info');
        Route::get('/tracking',   [AsesiController::class, 'tracking'])->name('tracking');
        Route::get('/schedule',   [AsesiController::class, 'schedule'])->name('schedule');

        // Complete data
        Route::get('/complete-data',  [AsesiController::class, 'completeData'])->name('complete-data');
        Route::post('/complete-data', [AsesiController::class, 'storeData'])->name('store-data');

        // Payment
        Route::get('/payment',          [PaymentController::class, 'show'])->name('payment');
        Route::post('/payment/upload',  [PaymentController::class, 'uploadBukti'])->name('payment.upload-bukti');
        Route::get('/payment/status',   [PaymentController::class, 'status'])->name('payment.status');
        Route::get('/payment/invoice', [AsesiController::class, 'downloadInvoice'])->name('payment.invoice');

        // Pre-assessment
        Route::get('/pre-assessment',  [AsesiController::class, 'preAssessment'])->name('pre-assessment');
        Route::post('/pre-assessment', [AsesiController::class, 'submitPreAssessment'])->name('pre-assessment.submit');

        // Certificate
        Route::get('/certificate',          [AsesiController::class, 'certificate'])->name('certificate');
        Route::get('/certificate/download', [AsesiController::class, 'downloadCertificate'])->name('certificate.download');

        // APL-01
        Route::get('/apl01',          [AsesiController::class, 'aplsatuForm'])->name('apl01');
        Route::post('/apl01/update',  [AsesiController::class, 'aplsatuUpdate'])->name('apl01.update');
        Route::post('/apl01/submit',  [AsesiController::class, 'aplsatuSubmit'])->name('apl01.submit');
        Route::get('/apl01/pdf',      [AsesiController::class, 'aplsatuPdf'])->name('apl01.pdf');
        Route::post('/apl01/bukti/save', [AsesiController::class, 'aplsatuBuktiSave'])->name('apl01.bukti.save');
        Route::post('/apl01/gdrive', [AsesiController::class, 'aplsatuGdriveSave'])->name('apl01.gdrive');

        // APL-02
        Route::get('/apldua',         [AsesiController::class, 'apldua'])->name('apldua');
        Route::post('/apldua/save',   [AsesiController::class, 'apldua_save'])->name('apldua.save');
        Route::post('/apldua/submit', [AsesiController::class, 'apldua_submit'])->name('apldua.submit');
        Route::get('/apldua/pdf',     [AsesiController::class, 'aplduaPdf'])->name('apldua.pdf');

        // FR.AK.01
        Route::get('/frak01',       [FrAk01AsesiController::class, 'showAsesi'])->name('frak01');
        Route::post('/frak01/sign', [FrAk01AsesiController::class, 'signAsesi'])->name('frak01.sign');
        Route::get('/frak01/pdf',   [FrAk01AsesiController::class, 'asesiPdf'])->name('frak01.pdf');
        Route::post('/frak01/bukti/save', [FrAk01AsesiController::class, 'saveBukti'])->name('frak01.bukti.save');

        // FR.AK.03 Umpan Balik
        Route::get('/umpan-balik', [\App\Http\Controllers\Asesi\FrAk03Controller::class, 'index'])
            ->name('frak03.index');
        Route::post('/umpan-balik', [\App\Http\Controllers\Asesi\FrAk03Controller::class, 'submit'])
            ->name('frak03.submit');

        // FR.AK.04 — Banding Asesmen (opsional)
        Route::get('/frak04',        [FrAk04AsesiController::class, 'showAsesi'])->name('frak04');
        Route::post('/frak04/submit', [FrAk04AsesiController::class, 'submitAsesi'])->name('frak04.submit');
        Route::get('/frak04/pdf',    [FrAk04AsesiController::class, 'asesiPdf'])->name('frak04.pdf');

        // Surveilans Pemegang Sertifikat (setelah FR.AK.04; info tambahan)
        Route::get('/surveilans',     [\App\Http\Controllers\Asesi\SurveilansController::class, 'show'])->name('surveilans');
        Route::post('/surveilans',    [\App\Http\Controllers\Asesi\SurveilansController::class, 'submit'])->name('surveilans.submit');
        Route::get('/surveilans/pdf', [\App\Http\Controllers\Asesi\SurveilansController::class, 'pdf'])->name('surveilans.pdf');

        Route::get('/dokumen-ujikom',        [AsesiController::class, 'ujikomIndex'])->name('ujikom.index');
        Route::post('/dokumen-ujikom/simpan', [AsesiController::class, 'ujikomSimpan'])->name('ujikom.simpan');

        Route::get('/documents', [AsesiController::class, 'documents'])->name('documents');

        Route::prefix('soal')->name('soal.')->group(function () {
            // Halaman ujian teori
            Route::get('/teori/intro',         [SoalAsesiController::class, 'teoriIntro'])->name('teori.intro');
            Route::get('/teori',         [SoalAsesiController::class, 'teoriIndex'])->name('teori.index');
            Route::post('/teori/mulai',  [SoalAsesiController::class, 'teoriMulai'])->name('teori.mulai');
            Route::post('/teori/save',   [SoalAsesiController::class, 'teoriSave'])->name('teori.save');
            Route::post('/teori/submit', [SoalAsesiController::class, 'teoriSubmit'])->name('teori.submit');

            // Soal Observasi
            Route::get('/observasi',              [SoalAsesiController::class, 'observasiIndex'])->name('observasi.index');
            Route::post('/observasi/save-link',   [SoalAsesiController::class, 'observasiSaveLink'])->name('observasi.save');

            // Download paket observasi (PDF) — asesi hanya bisa download dari jadwal mereka
            Route::get('/observasi/paket/{paket}/download', [SoalAsesiController::class, 'downloadPaket'])
                ->name('observasi.download');
            Route::get('/observasi/paket/{paket}/download-lampiran', [SoalAsesiController::class, 'downloadLampiran'])
                ->name('observasi.download-lampiran');
        });
    });

    Route::get('sertifikat-fisik', [AsesiController::class, 'sertifikatFisikForm'])->name('sertifikat-fisik');
    Route::post('sertifikat-fisik', [AsesiController::class, 'sertifikatFisikStore'])->name('sertifikat-fisik.store');
});

/*
|--------------------------------------------------------------------------
| TUK
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:tuk'])->prefix('tuk')->name('tuk.')->group(function () {

    Route::get('/dashboard', [TukController::class, 'dashboard'])->name('dashboard');

    // Collective registration
    Route::get('/collective-registration',  [TukController::class, 'collectiveRegistration'])->name('collective');
    Route::post('/collective-registration', [TukController::class, 'storeCollectiveRegistration'])->name('collective.store');
    Route::get('/collective/payments',      [TukController::class, 'collectivePayments'])->name('collective.payments');

    Route::prefix('collective/payment/{batchId}')->name('collective.payment.')->group(function () {
        Route::get('/',              [TukController::class, 'collectivePayment'])->name('index');
        Route::post('/create-token', [TukController::class, 'createCollectiveSnapToken'])->name('create-token');
        Route::get('/finish',        [TukController::class, 'collectivePaymentFinish'])->name('finish');
        Route::post('/check-status', [TukController::class, 'checkCollectivePaymentStatus'])->name('check');
        Route::get('/invoice',       [TukController::class, 'downloadCollectiveInvoice'])->name('invoice');
    });

    Route::get('/collective/download-template/{type}', [TukController::class, 'downloadTemplate'])->name('collective.download-template');
    Route::post('/collective/parse-file',              [TukController::class, 'parseParticipantsFile'])->name('collective.parse-file');
    Route::post('/collective/check-duplicates', [TukController::class, 'checkDuplicates'])->name('collective.check-duplicates');

    // Asesi
    Route::get('/asesi',           [TukController::class, 'asesi'])->name('asesi');
    Route::get('/asesi/{asesmen}', [TukController::class, 'asesiDetail'])->name('asesi.show');
    Route::get('/batch/{batchId}', [TukController::class, 'batchDetail'])->name('batch.detail');
    Route::patch('/batch/{batchId}/change-skema', [TukController::class, 'changeBatchSkema'])->name('batch.change-skema');
    Route::post('/asesi/{asesmen}/request-hapus', [TukController::class, 'requestHapusMandiri'])->name('asesi.request-hapus');

    // Jadwal
    Route::prefix('schedules')->name('schedules.')->group(function () {
        Route::get('/',                         [TukController::class, 'schedules'])->name('index');
        Route::post('/batch-create',            [TukController::class, 'batchCreateSchedule'])->name('batch-create');
        Route::get('/{schedule}/view',          [TukController::class, 'viewSchedule'])->name('view');
        Route::get('/{schedule}/edit',          [TukController::class, 'editSchedule'])->name('edit');
        Route::put('/{schedule}/update-ajax',   [TukController::class, 'updateScheduleAjax'])->name('update-ajax');
        Route::delete('/{schedule}/delete-ajax', [TukController::class, 'deleteScheduleAjax'])->name('delete-ajax');
        Route::put('/{schedule}',               [TukController::class, 'updateScheduleSubmit'])->name('update');
        Route::delete('/{schedule}',            [TukController::class, 'deleteSchedule'])->name('delete');
        Route::post('/export/{groupKey}',       [TukController::class, 'exportScheduleBatch'])->name('export-batch');
    });

    // Verifikasi
    Route::prefix('verifications')->name('verifications.')->group(function () {
        Route::get('/',              [TukVerificationController::class, 'index'])->name('index');
        Route::get('/{asesmen}',     [TukController::class, 'showVerification'])->name('show');
        Route::post('/{asesmen}',    [TukVerificationController::class, 'process'])->name('process');
        Route::post('/batch/process', [TukVerificationController::class, 'processBatch'])->name('batch');
    });

    Route::post('/batch/{batchId}/add-participant', [TukController::class, 'addParticipantToBatch'])->name('batch.add-participant');
    Route::delete('/batch/{batchId}/remove-participant/{asesmen}', [TukController::class, 'removeParticipantFromBatch'])->name('batch.remove-participant');

    Route::prefix('invoice-kolektif')->name('invoice-kolektif.')->group(function () {
        Route::get('/',                                  [TukAngsuranController::class, 'index'])->name('index');
        Route::post('/angsuran/{payment}/upload-bukti',  [TukAngsuranController::class, 'uploadBukti'])->name('upload-bukti');
        Route::get('/bukti/{payment}',                   [TukAngsuranController::class, 'downloadBukti'])->name('bukti');
        Route::get('/{invoice}',                         [TukAngsuranController::class, 'show'])->name('show');
        Route::post('/{invoice}/angsuran',               [TukAngsuranController::class, 'storeAngsuran'])->name('angsuran.store');
        Route::get('/{invoice}/pdf',                     [TukAngsuranController::class, 'pdf'])->name('pdf');
    });
});

/*
|--------------------------------------------------------------------------
| Asesor
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:asesor'])->prefix('asesor')->name('asesor.')->group(function () {

    Route::get('/dashboard', [AsesorController::class, 'dashboard'])->name('dashboard');

    // Jadwal
    Route::get('/schedule',          [AsesorController::class, 'schedule'])->name('schedule');
    Route::get('/schedule/{schedule}', [AsesorController::class, 'scheduleDetail'])->name('schedule.detail');
    Route::get('/schedule/{schedule}/daftar-hadir', [AsesorController::class, 'daftarHadir'])->name('schedule.daftar-hadir');
    Route::post('/schedule/{schedule}/daftar-hadir/verifikasi', [AsesorController::class, 'verifikasiDaftarHadir'])->name('schedule.daftar-hadir.verifikasi');
    // SK download untuk asesor
    Route::get('/schedule/{schedule}/sk', [AsesorController::class, 'downloadSk'])->name('schedule.sk.download');

    // Download paket observasi
    Route::get('/observasi/paket/{paket}/download', [AsesorController::class, 'downloadPaketObservasi'])->name('observasi.download-paket');
    Route::get('/observasi/paket/{paket}/download-lampiran', [AsesorController::class, 'downloadLampiranObservasi'])->name('observasi.download-lampiran');

    // Daftar hadir AJAX
    Route::post('/asesmen/{asesmen}/hadir', [AsesorController::class, 'toggleHadir'])->name('asesmen.hadir');

    // Asesi di dalam jadwal
    Route::prefix('schedule/{schedule}/asesi/{asesmen}')->name('asesi.')->group(function () {
        Route::get('/',               [AsesorController::class, 'asesiDetail'])->name('detail');
        Route::post('/apl02/verify',  [AsesorController::class, 'verifyApl02'])->name('apl02.verify');  // note: name jadi asesor.asesi.apl02.verify
        Route::post('/observasi/reopen',       [AsesorController::class, 'reopenObservasi'])->name('observasi.reopen');
        Route::post('/observasi/close-reopen', [AsesorController::class, 'closeReopenObservasi'])->name('observasi.close-reopen');
        Route::get('/apl01/preview',  [AsesorController::class, 'previewApl01'])->name('apl01.preview');
        Route::post('/apl01/gdrive',  [AsesorController::class, 'updateApl01Gdrive'])->name('apl01.gdrive');
        Route::get('/apl02/preview',  [AsesorController::class, 'previewApl02'])->name('apl02.preview');
    });

    // FR.AK.01 untuk asesor — hanya bisa akses asesmen yang dijadwalkan ke dia
    Route::prefix('schedule/{schedule}/asesi/{asesmen}/frak01')->name('frak01.')->group(function () {
        Route::get('/',      [FrAk01Controller::class, 'show'])->name('show');
        Route::post('/sign', [FrAk01Controller::class, 'signAsesor'])->name('sign');
        Route::get('/pdf',   [FrAk01Controller::class, 'previewPdf'])->name('pdf');
        Route::post('/return', [FrAk01Controller::class, 'returnFrak01'])->name('return');
        Route::post('/reset-verified', [FrAk01Controller::class, 'resetVerified'])->name('reset-verified');
    });

    // Perhatian: route lama pakai name asesor.apl02.verify — tambahkan alias agar tidak break
    Route::post(
        '/schedule/{schedule}/asesi/{asesmen}/apl02/verify',
        [AsesorController::class, 'verifyApl02']
    )->name('apl02.verify');

    // Alias untuk akses langsung dari dashboard (tanpa masuk ke detail asesmen)
    Route::get('/dokumen/sk', [AsesorController::class, 'dokumentSk'])->name('dokumen.sk');

    // FR.AK.04 untuk asesor — hanya preview PDF (tanpa tanda tangan)
    Route::prefix('schedule/{schedule}/asesi/{asesmen}/frak04')->name('frak04.')->group(function () {
        Route::get('/pdf', [FrAk04AsesorController::class, 'previewPdf'])->name('pdf');
    });

    Route::post('/dokumen/sk/upload',    [AsesorController::class, 'uploadSk'])->name('sk.upload');
    Route::get('/dokumen/sk/download',   [AsesorController::class, 'downloadSkPengangkatan'])->name('sk.download');
    Route::delete('/dokumen/sk',         [AsesorController::class, 'deleteSkPengangkatan'])->name('sk.delete');
    Route::get('/dokumen/sk',            [AsesorController::class, 'documentSk'])->name('dokumen.sk');


    Route::prefix('/jadwal/{schedule}')->name('jadwal.')->group(function () {

        // Template download (nama asesi sudah ter-inject)
        Route::get('/template/observasi/{soalObservasi}', [HasilPenilaianController::class, 'downloadTemplateObservasi'])->name('template.observasi');
        Route::get('/template/portofolio/{portofolio}',   [HasilPenilaianController::class, 'downloadTemplatePortofolio'])->name('template.portofolio');

        // Hasil observasi
        Route::post('/observasi/{soalObservasi}/upload',  [HasilPenilaianController::class, 'uploadObservasi'])->name('observasi.upload');
        Route::delete('/observasi/{soalObservasi}/hapus', [HasilPenilaianController::class, 'hapusObservasi'])->name('observasi.hapus');
        Route::get('/observasi/{soalObservasi}/download', [HasilPenilaianController::class, 'downloadObservasi'])->name('observasi.download');
        Route::get('/observasi/{soalObservasi}/form-penilaian', [HasilPenilaianController::class, 'downloadFormPenilaianObservasi'])->name('observasi.form-penilaian');

        // Hasil portofolio
        Route::post('/portofolio/{portofolio}/upload',          [HasilPenilaianController::class, 'uploadPortofolio'])->name('portofolio.upload');
        Route::delete('/portofolio/{portofolio}/hapus',         [HasilPenilaianController::class, 'hapusPortofolio'])->name('portofolio.hapus');
        Route::get('/portofolio/{portofolio}/download',         [HasilPenilaianController::class, 'downloadPortofolio'])->name('portofolio.download');
        Route::get('/portofolio/{portofolio}/form-penilaian',   [HasilPenilaianController::class, 'downloadFormPenilaianPortofolio'])->name('portofolio.form-penilaian');
        Route::get('/portofolio/{portofolio}/kisi-kisi', [HasilPenilaianController::class, 'downloadKisiKisiPortofolio'])->name('portofolio.kisi-kisi');

        // Berita acara
        Route::get('/berita-acara',              [HasilPenilaianController::class, 'beritaAcara'])->name('berita-acara');
        Route::post('/berita-acara/simpan',      [HasilPenilaianController::class, 'simpanBeritaAcara'])->name('berita-acara.simpan');
        Route::post('/berita-acara/upload-file', [HasilPenilaianController::class, 'uploadFileBeritaAcara'])->name('berita-acara.upload-file');
        Route::get('/berita-acara/download-file', [HasilPenilaianController::class, 'downloadFileBeritaAcara'])->name('berita-acara.download-file');
        Route::get('/berita-acara/pdf',          [HasilPenilaianController::class, 'pdfBeritaAcara'])->name('berita-acara.pdf');
        Route::post('/berita-acara/tanda-tangan', [HasilPenilaianController::class, 'tandaTanganBeritaAcara'])->name('berita-acara.tanda-tangan');

        Route::post('/asesi/{asesmen}/reset-submit-teori', [HasilPenilaianController::class, 'resetSubmitTeori'])
            ->name('asesi.reset-submit-teori');
    });

    Route::post('/jadwal/{schedule}/mulai', [AsesorController::class, 'mulaiAsesmen'])
        ->name('schedule.mulai');

    Route::post('/jadwal/{schedule}/daftar-hadir/sign', [AsesorController::class, 'verifikasiDaftarHadir'])
        ->name('schedule.daftar-hadir.sign');

    Route::post('/jadwal/{schedule}/berita-acara/sign', [HasilPenilaianController::class, 'signBeritaAcara'])
        ->name('jadwal.berita-acara.sign');

    Route::post('/jadwal/{schedule}/foto-dokumentasi', [AsesorController::class, 'uploadFotoDokumentasi'])
        ->name('schedule.foto-dokumentasi.upload');
    Route::delete('/jadwal/{schedule}/foto-dokumentasi/{slot}', [AsesorController::class, 'hapusFotoDokumentasi'])
        ->name('schedule.foto-dokumentasi.hapus');
    Route::get('/jadwal/{schedule}/foto-dokumentasi/{slot}', [AsesorController::class, 'previewFotoDokumentasi'])
        ->name('schedule.foto-dokumentasi.preview');
    Route::post('/jadwal/{schedule}/catatan-asesor', [AsesorController::class, 'simpanCatatanAsesor'])
        ->name('schedule.catatan-asesor.simpan');

    Route::post('/jadwal/{schedule}/asesi/{asesmen}/mulai', [AsesorController::class, 'mulaiAsesmenSingle'])
        ->name('schedule.asesi.mulai');

    Route::prefix('honor')->name('honor.')->group(function () {
        Route::get('/',                          [HonorController::class, 'index'])->name('index');
        Route::get('/{honor}',                   [HonorController::class, 'show'])->name('show');
        Route::post('/{honor}/konfirmasi',       [HonorController::class, 'konfirmasi'])->name('konfirmasi');
        Route::get('/{honor}/bukti/download',    [HonorController::class, 'downloadBukti'])->name('bukti.download');
        Route::get('/{honor}/kwitansi',          [HonorController::class, 'downloadKwitansi'])->name('kwitansi');
    });

    Route::get('/biaya-operasional', [BiayaOperasionalAsesorController::class, 'index'])->name('biaya-operasional.index');
    Route::prefix('rekening')->name('rekening.')->group(function () {
        Route::post('/',             [AsesorRekeningController::class, 'asesorStore'])->name('store');
        Route::put('/{rekening}',    [AsesorRekeningController::class, 'asesorUpdate'])->name('update');
        Route::delete('/{rekening}', [AsesorRekeningController::class, 'asesorDestroy'])->name('destroy');
    });

    Route::post('/documents', [AsesorDocumentController::class, 'storeSelf'])
        ->name('documents.store');
    Route::get('/documents/{document}/download', [AsesorDocumentController::class, 'downloadSelf'])
        ->name('documents.download');
    Route::delete('/documents/{document}', [AsesorDocumentController::class, 'destroySelf'])
        ->name('documents.destroy');
});

// Upload foto asesor — hanya untuk role asesor, karena terkait profile yang akan diverifikasi admin
Route::post('/profile/foto-asesor', [ProfileController::class, 'uploadFotoAsesor'])
    ->name('profile.upload-foto-asesor')
    ->middleware('role:asesor');
Route::delete('/profile/foto-asesor', [ProfileController::class, 'deleteFotoAsesor'])
    ->name('profile.delete-foto-asesor')
    ->middleware('role:asesor');
Route::put('/profile/asesor-data', [ProfileController::class, 'updateAsesorData'])
    ->name('profile.update-asesor-data')
    ->middleware('role:asesor');

// Bukti biaya operasional: dibuka lewat aplikasi (tanpa storage:link), untuk bendahara & direktur.
Route::middleware(['auth', 'role:bendahara,direktur'])
    ->get('/biaya-operasional/{biayaOperasional}/bukti/{jenis}', [\App\Http\Controllers\Bendahara\BiayaOperasionalController::class, 'bukti'])
    ->whereIn('jenis', ['transaksi', 'kegiatan'])
    ->name('biaya-operasional.bukti');

// ── Routes Direktur ─────────────────────────────────────────
Route::prefix('direktur')
    ->name('direktur.')
    ->middleware(['auth', 'role:direktur'])
    ->group(function () {

        // Dashboard
        Route::get('/', [DirekturDashboardController::class, 'index'])->name('dashboard');

        // Jadwal — approval workflow
        Route::prefix('schedules')->name('schedules.')->group(function () {
            Route::get('/',                    [DirekturScheduleController::class, 'index'])->name('index');
            Route::get('/{schedule}',          [DirekturScheduleController::class, 'show'])->name('show');
            Route::post('/{schedule}/approve', [DirekturScheduleController::class, 'approve'])->name('approve');
            Route::post('/{schedule}/reject',  [DirekturScheduleController::class, 'reject'])->name('reject');
            Route::get('/{schedule}/sk',       [DirekturScheduleController::class, 'downloadSk'])->name('sk.download');
            Route::post('/{schedule}/sk/regenerate', [DirekturScheduleController::class, 'regenerateSk'])->name('sk.regenerate');
        });

        Route::prefix('sk-ujikom')->name('sk-ujikom.')->group(function () {
            Route::get('/',                          [DirekturSkUjikomController::class, 'index'])->name('index');
            Route::get('/{skUjikom}',                [DirekturSkUjikomController::class, 'show'])->name('show');
            Route::get('/{skUjikom}/preview',        [DirekturSkUjikomController::class, 'preview'])->name('preview');
            Route::post('/{skUjikom}/approve',       [DirekturSkUjikomController::class, 'approve'])->name('approve');
            Route::post('/{skUjikom}/reject',        [DirekturSkUjikomController::class, 'reject'])->name('reject');
            Route::get('/{skUjikom}/download',       [DirekturSkUjikomController::class, 'download'])->name('download');
            Route::post('/{skUjikom}/regenerate',     [DirekturSkUjikomController::class, 'regenerate'])->name('regenerate');
        });

        Route::get('/jadwal/{schedule}/berita-acara/pdf', [DirekturSkUjikomController::class, 'pdfBeritaAcara'])
            ->name('jadwal.berita-acara.pdf');

        Route::get('/jadwal/{schedule}/berita-acara/download', [DirekturSkUjikomController::class, 'downloadFileBeritaAcara'])
            ->name('jadwal.berita-acara.download-file');

        Route::get('/rekap-pendapatan', [RekapPendapatanController::class, 'index'])
            ->name('rekap-pendapatan');


        Route::prefix('keuangan')
            ->name('keuangan.')
            ->group(function () {

                $ctrl = DirekturKeuanganController::class;

                // ── Dashboard ──────────────────────────────────────────────────────
                Route::get('/', [$ctrl, 'index'])->name('index');

                // ── Laporan Keuangan ───────────────────────────────────────────────
                Route::get('/laba-rugi',       [$ctrl, 'labaRugi'])->name('laba-rugi');
                Route::get('/neraca',          [$ctrl, 'neraca'])->name('neraca');
                Route::get('/arus-kas',        [$ctrl, 'arusKas'])->name('arus-kas');
                Route::get('/perubahan-modal', [$ctrl, 'perubahanModal'])->name('perubahan-modal');
                Route::get('/distribusi',      [$ctrl, 'distribusi'])->name('distribusi');

                // ── Jurnal (export HARUS sebelum non-export) ───────────────────────
                Route::get('/transaksi-harian/export', [$ctrl, 'exportTransaksiHarian'])->name('transaksi-harian.export');
                Route::get('/transaksi-harian',        [$ctrl, 'transaksiHarian'])->name('transaksi-harian');
                Route::get('/buku-besar/export',       [$ctrl, 'exportBukuBesar'])->name('buku-besar.export');
                Route::get('/buku-besar',              [$ctrl, 'bukuBesar'])->name('buku-besar');

                // ── CoA ────────────────────────────────────────────────────────────
                Route::get('/coa', [$ctrl, 'coa'])->name('coa');

                // ── Rekap & Biaya ──────────────────────────────────────────────────
                Route::get('/rekap-pendapatan',  [$ctrl, 'rekapPendapatan'])->name('rekap-pendapatan');
                Route::get('/biaya-operasional', [$ctrl, 'biayaOperasional'])->name('biaya-operasional');

                // ── Pembayaran Mandiri ─────────────────────────────────────────────
                Route::get('/pembayaran-mandiri', [$ctrl, 'pembayaranMandiri'])->name('pembayaran-mandiri');

                // ── Pembayaran Kolektif (static sebelum wildcard) ──────────────────
                Route::get('/pembayaran-kolektif',            [$ctrl, 'pembayaranKolektif'])->name('pembayaran-kolektif');
                Route::get('/pembayaran-kolektif/tuk/{tuk}',  [$ctrl, 'pembayaranKolektifTuk'])->name('pembayaran-kolektif.tuk');
                Route::get('/pembayaran-kolektif/{invoice}',  [$ctrl, 'pembayaranKolektifDetail'])->name('pembayaran-kolektif.detail');

                // ── Honor (payment HARUS sebelum {asesor} wildcard) ───────────────
                Route::get('/honor',                  [$ctrl, 'honor'])->name('honor');
                Route::get('/honor/payment/{honor}',  [$ctrl, 'honorPayment'])->name('honor.payment');
                Route::get('/honor/{asesor}',          [$ctrl, 'honorDetail'])->name('honor.detail');

                // ══════════════════════════════════════════════════════════════════
                // DOWNLOAD PASSTHROUGH
                // Semua download via route direktur agar tidak kena middleware bendahara
                // ══════════════════════════════════════════════════════════════════

                // ── Pembayaran Mandiri ─────────────────────────────────────────────
                Route::get('/download/bukti-mandiri/{payment}', [BendaharaController::class, 'downloadBukti'])
                    ->name('download.bukti-mandiri');

                Route::get('/download/invoice-mandiri/{payment}', [BendaharaController::class, 'downloadInvoiceIndividu'])
                    ->name('download.invoice-mandiri');

                Route::get('/download/kwitansi-mandiri/{payment}', [BendaharaController::class, 'kwitansiIndividu'])
                    ->name('download.kwitansi-mandiri');

                // ── Pembayaran Kolektif ────────────────────────────────────────────
                Route::get('/download/invoice-kolektif/{invoice}', [BendaharaController::class, 'kolektifInvoicePdf'])
                    ->name('download.invoice-kolektif');

                Route::get('/download/kwitansi-kolektif/{invoice}', [BendaharaController::class, 'kolektifKwitansi'])
                    ->name('download.kwitansi-kolektif');

                Route::get('/download/bukti-angsuran/{payment}', [BendaharaController::class, 'kolektifBuktiBayar'])
                    ->name('download.bukti-angsuran');

                // ── Honor ──────────────────────────────────────────────────────────
                Route::get('/download/bukti-honor/{honor}', [HonorAsesorController::class, 'downloadBukti'])
                    ->name('download.bukti-honor');

                Route::get('/download/kwitansi-honor/{honor}', [HonorAsesorController::class, 'pdfKwitansi'])
                    ->name('download.kwitansi-honor');

                // ── Rekap Pendapatan ───────────────────────────────────────────────
                Route::get('/download/rekap-pendapatan', [RekapPendapatanController::class, 'export'])
                    ->name('download.rekap-pendapatan');
            });
    });


// ─── Manajer Sertifikasi (Certification Manager) ───────────────────────────────
Route::middleware(['auth', 'role:manajer_sertifikasi'])
    ->prefix('manajer-sertifikasi')
    ->name('manajer-sertifikasi.')
    ->group(function () {

        // Dashboard
        Route::get('/', [ManajerDashboardController::class, 'index'])->name('index');
        Route::get('/distribusi', [ManajerDashboardController::class, 'distribusi'])->name('distribusi');

        Route::prefix('sk-ujikom')->name('sk-ujikom.')->group(function () {
            Route::get('/',                    [SkUjikomController::class, 'index'])->name('index');
            Route::get('/buat/{batchId}',      [SkUjikomController::class, 'create'])->name('create');
            Route::post('/',                   [SkUjikomController::class, 'store'])->name('store');
            Route::get('/{skUjikom}/preview',    [SkUjikomController::class, 'preview'])->name('preview');
            Route::get('/{skUjikom}',          [SkUjikomController::class, 'show'])->name('show');
            Route::get('/{skUjikom}/download', [SkUjikomController::class, 'download'])->name('download');
        });

        // Schedule Detail & Result Management
        Route::prefix('/jadwal/{schedule}')->name('jadwal.')->group(function () {
            Route::get('/', [DistribusiSoalController::class, 'show'])->name('show');
            Route::get('/rekap', [DistribusiSoalController::class, 'rekapPenilaian'])->name('rekap');
            Route::get('/rekap/observasi/{soalObservasi}/download', [DistribusiSoalController::class, 'downloadHasilObservasi'])->name('rekap.download-observasi');
            Route::get('/rekap/portofolio/{portofolio}/download', [DistribusiSoalController::class, 'downloadHasilPortofolio'])->name('rekap.download-portofolio');
            Route::get('/rekap/berita-acara/download', [DistribusiSoalController::class, 'downloadFileBeritaAcara'])->name('rekap.download-ba');
            Route::get('/daftar-hadir', [DistribusiSoalController::class, 'daftarHadir'])->name('daftar-hadir');

            // Form Penilaian (Observasi)
            Route::post('/observasi/{soalObservasi}/form-penilaian', [DistribusiSoalController::class, 'uploadFormPenilaianObservasi'])->name('observasi.form-penilaian.upload');
            Route::get('/observasi/{soalObservasi}/form-penilaian', [DistribusiSoalController::class, 'downloadFormPenilaianObservasi'])->name('observasi.form-penilaian.download');
            Route::delete('/observasi/{soalObservasi}/form-penilaian', [DistribusiSoalController::class, 'hapusFormPenilaianObservasi'])->name('observasi.form-penilaian.hapus');

            // Form Penilaian (Portofolio)
            Route::post('/portofolio/{portofolio}/form-penilaian', [DistribusiSoalController::class, 'uploadFormPenilaianPortofolio'])->name('portofolio.form-penilaian.upload');
            Route::delete('/portofolio/{portofolio}/form-penilaian', [DistribusiSoalController::class, 'hapusFormPenilaianPortofolio'])->name('portofolio.form-penilaian.hapus');
            Route::get('/portofolio/{portofolio}/form-penilaian', [DistribusiSoalController::class, 'downloadFormPenilaianPortofolio'])->name('portofolio.form-penilaian.download');
            Route::post('/portofolio/{portofolio}/kisi-kisi',   [DistribusiSoalController::class, 'uploadKisiKisiPortofolio'])->name('portofolio.kisi-kisi.upload');
            Route::get('/portofolio/{portofolio}/kisi-kisi',    [DistribusiSoalController::class, 'downloadKisiKisiPortofolio'])->name('portofolio.kisi-kisi.download');
            Route::delete('/portofolio/{portofolio}/kisi-kisi', [DistribusiSoalController::class, 'hapusKisiKisiPortofolio'])->name('portofolio.kisi-kisi.hapus');
            Route::get('/berita-acara/pdf', [DistribusiSoalController::class, 'pdfBeritaAcara'])->name('berita-acara.pdf');
        });

        Route::prefix('hasil-asesmen')->name('hasil-asesmen.')->group(function () {
            Route::get('/',                              [HasilAsesmenController::class, 'index'])->name('index');
            Route::get('/jadwal/{schedule}',             [HasilAsesmenController::class, 'showJadwal'])->name('jadwal');
            Route::get('/jadwal/{schedule}/foto/{slot}', [HasilAsesmenController::class, 'previewFoto'])->name('foto');
            Route::get('/batch/{batchId}',               [HasilAsesmenController::class, 'showBatch'])->name('batch');
        });

        Route::prefix('export-hasil-teori')->name('export-hasil-teori.')->group(function () {
            Route::get('/', [\App\Http\Controllers\ManajerSertifikasi\ExportHasilTeoriController::class, 'index'])->name('index');
            Route::get('/batch/{batchId}', [\App\Http\Controllers\ManajerSertifikasi\ExportHasilTeoriController::class, 'exportBatch'])->name('batch');
            Route::get('/jadwal/{schedule}', [\App\Http\Controllers\ManajerSertifikasi\ExportHasilTeoriController::class, 'exportJadwal'])->name('jadwal');
            Route::get('/observasi/{batchId}',    [\App\Http\Controllers\ManajerSertifikasi\ExportHasilTeoriController::class, 'exportObservasi'])->name('observasi');
            Route::get('/berita-acara/{batchId}', [\App\Http\Controllers\ManajerSertifikasi\ExportHasilTeoriController::class, 'exportBeritaAcara'])->name('berita-acara');
        });

        // ── Bank Soal 1: Soal Observasi ──────────────────────────────────
        Route::prefix('soal-observasi')->name('soal-observasi.')->group(function () {
            Route::get('/', [DistribusiSoalController::class, 'indexSoalObservasi'])->name('index');
            Route::get('/create', [DistribusiSoalController::class, 'createSoalObservasi'])->name('create');
            Route::post('/', [DistribusiSoalController::class, 'storeSoalObservasi'])->name('store');

            // Paket (Package) Management
            Route::get('/paket/{paket}/download', [DistribusiSoalController::class, 'downloadPaketObservasi'])->name('paket.download');
            Route::delete('/paket/{paket}', [DistribusiSoalController::class, 'destroyPaketObservasi'])->name('paket.destroy');

            // Distribution to Schedules
            Route::post('/distribusi', [DistribusiSoalController::class, 'distribusiSoalObservasi'])->name('distribusi');
            Route::delete('/distribusi', [DistribusiSoalController::class, 'hapusDistribusiSoalObservasi'])->name('distribusi.hapus');

            // Wildcard route for individual items must be last
            Route::get('/{soalObservasi}', [DistribusiSoalController::class, 'showSoalObservasi'])->name('show');
            Route::delete('/{soalObservasi}', [DistribusiSoalController::class, 'destroySoalObservasi'])->name('destroy');
            Route::post('/{soalObservasi}/paket', [DistribusiSoalController::class, 'storePaketObservasi'])->name('paket.store');

            // [FIX] GET fallback — kalau upload terputus lalu URL POST di-reload, jangan 405
            Route::get('/{soalObservasi}/paket', function ($soalObservasi) {
                return redirect()->route('manajer-sertifikasi.soal-observasi.show', $soalObservasi)
                    ->with('error', 'Upload sebelumnya tidak terkirim. Silakan coba lagi.');
            })->name('paket.store.fallback');

            Route::get('/paket/{paket}/download-lampiran', [DistribusiSoalController::class, 'downloadLampiranObservasi'])->name('paket.download-lampiran');
        });

        // ── Bank Soal 2: Soal Teori (Theory Questions) ───────────────────────
        Route::prefix('soal-teori')->name('soal-teori.')->group(function () {
            Route::get('/', [DistribusiSoalController::class, 'indexSoalTeori'])->name('index');
            Route::post('/', [DistribusiSoalController::class, 'storeSoalTeori'])->name('store');
            Route::put('/{soalTeori}', [DistribusiSoalController::class, 'updateSoalTeori'])->name('update');
            Route::delete('/{soalTeori}', [DistribusiSoalController::class, 'destroySoalTeori'])->name('destroy');
            Route::post('/distribusi', [DistribusiSoalController::class, 'distribusiSoalTeori'])->name('distribusi');
            Route::get('/{skema}/teori/template', [DistribusiSoalController::class, 'downloadTemplateSoalTeori'])->name('teori.template');
            Route::post('/{skema}/teori/import', [DistribusiSoalController::class, 'importSoalTeori'])->name('teori.import');
        });

        // ── Bank Soal 3: Portofolio ──────────────────────────────────────
        Route::prefix('portofolio')->name('portofolio.')->group(function () {
            Route::get('/', [DistribusiSoalController::class, 'indexPortofolio'])->name('index');
            Route::get('/create', [DistribusiSoalController::class, 'createPortofolio'])->name('create');
            Route::post('/', [DistribusiSoalController::class, 'storePortofolio'])->name('store');
            // Distribution to Schedules
            Route::post('/distribusi', [DistribusiSoalController::class, 'distribusiPortofolio'])->name('distribusi');
            Route::delete('/distribusi', [DistribusiSoalController::class, 'hapusDistribusiPortofolio'])->name('distribusi.hapus');
            Route::get('/{portofolio}/download', [DistribusiSoalController::class, 'downloadPortofolio'])->name('download');
            Route::delete('/{portofolio}', [DistribusiSoalController::class, 'destroyPortofolio'])->name('destroy');
        });

        // ── Bank Soal (scoped per skema) ─────────────────────────────────
        Route::prefix('bank-soal')->name('bank-soal.')->group(function () {
            Route::get('/', [DistribusiSoalController::class, 'indexBankSoal'])->name('index');

            Route::get('/{skema}/teori/template', [DistribusiSoalController::class, 'downloadTemplateSoalTeori'])->name('teori.template');
            Route::post('/{skema}/teori/import', [DistribusiSoalController::class, 'importSoalTeori'])->name('teori.import');

            // ── Paket & Bulk (HARUS sebelum wildcard /{skema}/teori/{soalTeori}) ──
            Route::post('/{skema}/teori/paket',                        [DistribusiSoalController::class, 'storePaketSoalTeori'])->name('teori.paket.store');
            Route::delete('/{skema}/teori/paket/{paketSoalTeori}',     [DistribusiSoalController::class, 'destroyPaketSoalTeori'])->name('teori.paket.destroy');
            Route::post('/{skema}/teori/bulk-delete',                  [DistribusiSoalController::class, 'bulkDestroySoalTeori'])->name('teori.bulk-delete');
            Route::post('/{skema}/teori/bulk-pindah-paket',            [DistribusiSoalController::class, 'bulkPindahPaketSoalTeori'])->name('teori.bulk-pindah-paket');

            Route::get('/{skema}', [DistribusiSoalController::class, 'showBankSoal'])->name('show');

            // Soal Observasi
            Route::post('/{skema}/observasi', [DistribusiSoalController::class, 'storeSoalObservasiBySkema'])->name('observasi.store');
            Route::delete('/{skema}/observasi/{soalObservasi}', [DistribusiSoalController::class, 'destroySoalObservasiBySkema'])->name('observasi.destroy');
            Route::post('/{skema}/observasi/{soalObservasi}/paket', [DistribusiSoalController::class, 'storePaketBySkema'])->name('paket.store');

            // [FIX] GET fallback — kalau upload terputus lalu URL POST di-reload, jangan 405
            Route::get('/{skema}/observasi/{soalObservasi}/paket', function ($skema) {
                return redirect()->route('manajer-sertifikasi.bank-soal.show', $skema)
                    ->with('error', 'Upload sebelumnya tidak terkirim. Silakan coba lagi.')
                    ->withFragment('pane-observasi');
            })->name('paket.store.fallback');

            Route::get('/{skema}/paket/{paket}/download', [DistribusiSoalController::class, 'downloadPaketBySkema'])->name('paket.download');
            Route::delete('/{skema}/paket/{paket}', [DistribusiSoalController::class, 'destroyPaketBySkema'])->name('paket.destroy');
            Route::get('/{skema}/paket/{paket}/download-lampiran', [DistribusiSoalController::class, 'downloadLampiranBySkema'])->name('paket.download-lampiran');

            // Soal Teori — wildcard di bawah semua static
            Route::post('/{skema}/teori', [DistribusiSoalController::class, 'storeSoalTeoriBySkema'])->name('teori.store');
            Route::put('/{skema}/teori/{soalTeori}', [DistribusiSoalController::class, 'updateSoalTeoriBySkema'])->name('teori.update');
            Route::delete('/{skema}/teori/{soalTeori}', [DistribusiSoalController::class, 'destroySoalTeoriBySkema'])->name('teori.destroy');

            // Portofolio
            Route::post('/{skema}/portofolio', [DistribusiSoalController::class, 'storePortofolioBySkema'])->name('portofolio.store');
            Route::get('/{skema}/portofolio/{portofolio}/download', [DistribusiSoalController::class, 'downloadPortofolioBySkema'])->name('portofolio.download');
            Route::delete('/{skema}/portofolio/{portofolio}', [DistribusiSoalController::class, 'destroyPortofolioBySkema'])->name('portofolio.destroy');
        });

        Route::prefix('umpan-balik')->name('frak03.')->group(function () {
            Route::get('/', [\App\Http\Controllers\ManajerSertifikasi\FrAk03ManajerController::class, 'index'])
                ->name('index');
            Route::get('/jadwal/{schedule}', [\App\Http\Controllers\ManajerSertifikasi\FrAk03ManajerController::class, 'detail'])
                ->name('detail');
            Route::get('/jadwal/{schedule}/asesi/{asesmen}/pdf', [\App\Http\Controllers\ManajerSertifikasi\FrAk03ManajerController::class, 'exportPdf'])
                ->name('pdf');
        });
    });


// ─── Manajer Mutu (Quality Manager) ───────────────────────────────────────────
Route::middleware(['auth', 'role:manajer_mutu'])
    ->prefix('manajer-mutu')
    ->name('manajer-mutu.')
    ->group(function () {

        // Route statis dulu, sebelum wildcard {jenis}.
        Route::get('/', [ManajerMutuDashboardController::class, 'index'])->name('dashboard');
        Route::get('/audit-mutu', [ManajerMutuAuditController::class, 'index'])->name('audit-mutu');

        // Master kategori (khusus Direktori Dokumen)
        Route::prefix('kategori')->name('kategori.')->controller(ManajerMutuKategoriController::class)->group(function () {
            Route::get('/',              'index')->name('index');
            Route::post('/',             'store')->name('store');
            Route::put('/{kategori}',    'update')->name('update')->whereNumber('kategori');
            Route::delete('/{kategori}', 'destroy')->name('destroy')->whereNumber('kategori');
        });

        // Rekap Surveillance Asesi (hanya baca; verifikasi tetap di admin)
        Route::prefix('surveilans')->name('surveilans.')->controller(ManajerMutuSurveilansController::class)->group(function () {
            Route::get('/',                'index')->name('index');
            Route::get('/export',          'export')->name('export');
            Route::get('/{asesmen}',       'detail')->name('detail')->whereNumber('asesmen');
            Route::get('/{asesmen}/pdf',   'pdf')->name('pdf')->whereNumber('asesmen');
        });

        // Rekaman Asesmen (hanya baca): TUK → batch / mandiri → asesi → dokumen
        Route::prefix('rekam-asesi')->name('rekam-asesi.')->controller(\App\Http\Controllers\ManajerMutu\RekamAsesiController::class)->group(function () {
            Route::get('/',                          'index')->name('index');
            Route::get('/tuk/{tuk}',                 'tuk')->name('tuk')->whereNumber('tuk');
            Route::get('/tuk/{tuk}/mandiri',         'mandiri')->name('mandiri')->whereNumber('tuk');
            Route::get('/tuk/{tuk}/batch/{batch}',   'batch')->name('batch')->whereNumber('tuk');
            Route::get('/asesi/{asesmen}/zip',       'zip')->name('zip')->whereNumber('asesmen');
            Route::get('/asesi/{asesmen}/{dokumen}', 'dokumen')->name('dokumen')->whereNumber('asesmen')
                ->whereIn('dokumen', array_keys(\App\Http\Controllers\ManajerMutu\RekamAsesiController::DOKUMEN));
        });

        // Direktori: Dokumen, MUK, TUK, Skema, Pedoman — satu controller, dibedakan {jenis}.
        // MUK: Tahun → Skema → Folder → File (harus sebelum wildcard {jenis}).
        Route::prefix('muk')->name('muk.')->controller(\App\Http\Controllers\ManajerMutu\MukController::class)->group(function () {
            Route::get('/',                        'index')->name('index');
            Route::post('/tahun',                  'tahunStore')->name('tahun.store');
            Route::put('/tahun/{tahun}',           'tahunUpdate')->name('tahun.update')->whereNumber('tahun');
            Route::delete('/tahun/{tahun}',        'tahunDestroy')->name('tahun.destroy')->whereNumber('tahun');
            Route::post('/tahun/{tahun}/skema',    'skemaStore')->name('skema.store')->whereNumber('tahun');
            Route::put('/skema/{skema}',           'skemaUpdate')->name('skema.update')->whereNumber('skema');
            Route::delete('/skema/{skema}',        'skemaDestroy')->name('skema.destroy')->whereNumber('skema');
            Route::post('/skema/{skema}/folder',   'folderStore')->name('folder.store')->whereNumber('skema');
            Route::put('/folder/{folder}',         'folderUpdate')->name('folder.update')->whereNumber('folder');
            Route::delete('/folder/{folder}',      'folderDestroy')->name('folder.destroy')->whereNumber('folder');
            Route::post('/folder/{folder}/file',   'fileStore')->name('file.store')->whereNumber('folder');
            Route::put('/file/{dokumen}',          'fileUpdate')->name('file.update')->whereNumber('dokumen');
            Route::delete('/file/{dokumen}',       'fileDestroy')->name('file.destroy')->whereNumber('dokumen');
            Route::post('/impor/cek',              'imporCek')->name('impor.cek');
            Route::post('/impor/proses',           'imporProses')->name('impor.proses');
            Route::post('/impor/batal',            'imporBatal')->name('impor.batal');
        });

        // Kelola dokumen: semua jenis kecuali yang punya halaman sendiri (MUK).
        Route::prefix('{jenis}')
            ->whereIn('jenis', DokumenManajerMutu::jenisUmum())
            ->name('dokumen.')
            ->group(function () {
                Route::get('/',                   [ManajerMutuDokumenController::class, 'index'])->name('index');
                Route::post('/',                  [ManajerMutuDokumenController::class, 'store'])->name('store');
                Route::put('/{dokumen}',          [ManajerMutuDokumenController::class, 'update'])->name('update')->whereNumber('dokumen');
                Route::delete('/{dokumen}',       [ManajerMutuDokumenController::class, 'destroy'])->name('destroy')->whereNumber('dokumen');
                Route::patch('/{dokumen}/status', [ManajerMutuDokumenController::class, 'updateStatus'])->name('status')->whereNumber('dokumen');
            });

        // Preview & download: semua jenis, termasuk MUK.
        Route::prefix('{jenis}')
            ->whereIn('jenis', array_keys(DokumenManajerMutu::JENIS))
            ->name('dokumen.')
            ->group(function () {
                Route::get('/{dokumen}/preview',  [ManajerMutuDokumenController::class, 'preview'])->name('preview')->whereNumber('dokumen');
                Route::get('/{dokumen}/download', [ManajerMutuDokumenController::class, 'download'])->name('download')->whereNumber('dokumen');
            });
    });


Route::middleware(['auth', 'role:bendahara'])->prefix('bendahara')->name('bendahara.')->group(function () {

    Route::get('/', [BendaharaController::class, 'dashboard'])->name('dashboard');

    // ── Pembayaran Asesmen ─────────────────────────────────────────────────
    Route::prefix('payments')->name('payments.')->group(function () {

        // ── Kolektif (semua static sebelum wildcard) ──────────────────────────
        Route::post('/kolektif/invoice/store',             [BendaharaController::class, 'kolektifInvoiceStore'])->name('kolektif.invoice.store');
        Route::put('/kolektif/invoice/{invoice}',           [BendaharaController::class, 'kolektifInvoiceUpdate'])->name('kolektif.invoice.update');
        Route::post('/kolektif/invoice/{invoice}/send',     [BendaharaController::class, 'kolektifInvoiceSend'])->name('kolektif.invoice.send');
        Route::post('/kolektif/invoice/{invoice}/unsend',   [BendaharaController::class, 'kolektifInvoiceUnsend'])->name('kolektif.invoice.unsend');
        Route::delete('/kolektif/invoice/{invoice}',        [BendaharaController::class, 'kolektifInvoiceHapus'])->name('kolektif.invoice.hapus');
        Route::post('/kolektif/invoice/{invoice}/gabung',   [BendaharaController::class, 'kolektifInvoiceGabung'])->name('kolektif.invoice.gabung');
        Route::post('/kolektif/invoice/{invoice}/sinkron-peserta', [BendaharaController::class, 'kolektifInvoiceSinkronPeserta'])->name('kolektif.invoice.sinkron-peserta');
        Route::get('/kolektif/invoice/{invoice}/pdf',       [BendaharaController::class, 'kolektifInvoicePdf'])->name('kolektif.invoice.pdf');
        Route::get('/kolektif/invoice/{invoice}/kwitansi',  [BendaharaController::class, 'kolektifKwitansi'])->name('kolektif.invoice.kwitansi');
        Route::get('/kolektif/invoice/{invoice}/angsuran',  [BendaharaController::class, 'kolektifAngsuran'])->name('kolektif.angsuran.index');
        Route::post('/kolektif/invoice/{invoice}/angsuran', [BendaharaController::class, 'kolektifAngsuranStore'])->name('kolektif.angsuran.store');
        Route::post('/kolektif/angsuran/{payment}/upload-bukti', [BendaharaController::class, 'kolektifAngsuranUploadBukti'])->name('kolektif.angsuran.upload-bukti');
        Route::delete('/kolektif/angsuran/{payment}',       [BendaharaController::class, 'kolektifAngsuranHapus'])->name('kolektif.angsuran.hapus');
        Route::post('/kolektif/angsuran/{payment}/verify',  [BendaharaController::class, 'kolektifAngsuranVerify'])->name('kolektif.angsuran.verify');
        Route::get('/kolektif/angsuran/{payment}/bukti',    [BendaharaController::class, 'kolektifBuktiBayar'])->name('kolektif.angsuran.bukti');
        Route::post('/kolektif/tuk/{tuk}/invoice/bulk',     [BendaharaController::class, 'kolektifInvoiceStoreBulk'])->name('kolektif.invoice.bulk');
        Route::patch('/kolektif/invoice/{invoice}/update-nomor', [BendaharaController::class, 'kolektifInvoiceUpdateNomor'])
            ->name('kolektif.invoice.update-nomor');
        Route::get('/kolektif',           [BendaharaController::class, 'kolektif'])->name('kolektif');
        Route::get('/kolektif/tuk/{tuk}', [BendaharaController::class, 'kolektifTuk'])->name('kolektif.tuk');
        Route::get('/kolektif/{invoice}', [BendaharaController::class, 'kolektifDetail'])->name('kolektif.detail');

        // ── Individu ──────────────────────────────────────────────────────────
        Route::get('/',                         [BendaharaController::class, 'index'])->name('index');
        Route::get('/bukti/{payment}/download', [BendaharaController::class, 'downloadBukti'])->name('download-bukti');

        // Invoice & kwitansi individu — SEBELUM wildcard /{payment}
        Route::get('/{payment}/invoice',        [BendaharaController::class, 'downloadInvoiceIndividu'])->name('invoice');
        Route::get('/{payment}/kwitansi',       [BendaharaController::class, 'kwitansiIndividu'])->name('kwitansi');

        // Wildcard individu — PALING BAWAH
        Route::get('/{payment}',         [BendaharaController::class, 'show'])->name('show');
        Route::post('/{payment}/verify', [BendaharaController::class, 'verify'])->name('verify');
        Route::post('/{payment}/reject', [BendaharaController::class, 'reject'])->name('reject');
    });
    // ── Honor Asesor ──────────────────────────────────────────────────────
    Route::prefix('honor')->name('honor.')->group(function () {
        Route::get('/',                               [HonorAsesorController::class, 'index'])->name('index');
        // Honor yang sudah dibayar sebelum sistem — langsung dikonfirmasi
        Route::get('/historis/baru',          [\App\Http\Controllers\Bendahara\HonorHistorisController::class, 'create'])->name('historis.create');
        Route::post('/historis',              [\App\Http\Controllers\Bendahara\HonorHistorisController::class, 'store'])->name('historis.store');
        Route::get('/historis/{honor}/edit',  [\App\Http\Controllers\Bendahara\HonorHistorisController::class, 'edit'])->name('historis.edit');
        Route::put('/historis/{honor}',       [\App\Http\Controllers\Bendahara\HonorHistorisController::class, 'update'])->name('historis.update');
        Route::get('/{asesor}',                     [HonorAsesorController::class, 'show'])->name('show');
        Route::post('/{asesor}/store',                [HonorAsesorController::class, 'store'])->name('store');
        Route::get('/payment/{honor}',                [HonorAsesorController::class, 'showPayment'])->name('payment.show');
        Route::post('/payment/{honor}/bukti',         [HonorAsesorController::class, 'uploadBukti'])->name('payment.bukti');
        Route::get('/payment/{honor}/bukti/download', [HonorAsesorController::class, 'downloadBukti'])->name('payment.bukti.download');
        Route::get('/payment/{honor}/kwitansi',       [HonorAsesorController::class, 'pdfKwitansi'])->name('payment.kwitansi');
        Route::delete('/payment/{honor}', [HonorAsesorController::class, 'destroy'])->name('payment.destroy');
        Route::patch('/payment/{honor}/nomor',        [HonorAsesorController::class, 'updateNomor'])->name('payment.nomor.update');
        Route::patch('/payment/{honor}/uang-harian',  [HonorAsesorController::class, 'updateUangHarian'])->name('payment.uang-harian.update');
    });
    // ── Daftar semua invoice & kwitansi ───────────────────────────────────
    Route::get('/dokumen', [\App\Http\Controllers\Bendahara\DokumenKeuanganController::class, 'index'])->name('dokumen.index');

    // ── Rekap Pendapatan ──────────────────────────────────────────────────
    Route::get('/rekap-pendapatan', [RekapPendapatanController::class, 'index'])->name('rekap-pendapatan');

    // ── Biaya Operasional ─────────────────────────────────────────────────
    Route::prefix('biaya-operasional')->name('biaya-operasional.')->group(function () {
        Route::get('/',          [BiayaOperasionalController::class, 'index'])->name('index');
        Route::get('/create',    [BiayaOperasionalController::class, 'create'])->name('create');
        Route::post('/',         [BiayaOperasionalController::class, 'store'])->name('store');
        Route::get('/{biayaOperasional}/edit',   [BiayaOperasionalController::class, 'edit'])->name('edit');
        Route::put('/{biayaOperasional}',        [BiayaOperasionalController::class, 'update'])->name('update');
        Route::delete('/{biayaOperasional}',     [BiayaOperasionalController::class, 'destroy'])->name('destroy');
    });

    // ── Laporan ───────────────────────────────────────────────────────────
    Route::prefix('laporan-keuangan')->name('laporan-keuangan.')->group(function () {
        Route::get('/',                    [LaporanKeuanganController::class, 'index'])->name('index');
        Route::get('/edit-saldo',          [LaporanKeuanganController::class, 'editSaldo'])->name('edit-saldo');
        Route::post('/edit-saldo',         [LaporanKeuanganController::class, 'updateSaldo'])->name('update-saldo');
        Route::get('/laba-rugi',           [LaporanKeuanganController::class, 'labaRugi'])->name('laba-rugi');
        Route::get('/neraca',              [LaporanKeuanganController::class, 'neraca'])->name('neraca');
        Route::get('/arus-kas',            [LaporanKeuanganController::class, 'arusKas'])->name('arus-kas');
        Route::get('/perubahan-modal',     [LaporanKeuanganController::class, 'perubahanModal'])->name('perubahan-modal');
        Route::get('/distribusi',          [LaporanKeuanganController::class, 'distribusi'])->name('distribusi');
        Route::post('/distribusi',         [LaporanKeuanganController::class, 'updateDistribusi'])->name('distribusi.update');
        Route::post('/distribusi/jurnal-balik', [LaporanKeuanganController::class, 'jurnalBalik'])->name('jurnal-balik');
        Route::get('/transaksi-harian',    [LaporanKeuanganController::class, 'transaksiHarian'])->name('transaksi-harian');
        Route::get('/buku-besar',          [LaporanKeuanganController::class, 'bukuBesar'])->name('buku-besar');
        Route::get('/transaksi-harian/export', [LaporanKeuanganController::class, 'exportTransaksiHarian'])
            ->name('transaksi-harian.export');
        Route::get('/buku-besar/export',       [LaporanKeuanganController::class, 'exportBukuBesar'])
            ->name('buku-besar.export');
    });


    Route::get('/rekap-pendapatan/export', [RekapPendapatanController::class, 'export'])
        ->name('rekap-pendapatan.export');


    Route::prefix('coa')->name('coa.')->group(function () {
        Route::get('/',            [ChartOfAccountController::class, 'index'])->name('index');
        Route::get('/create',      [ChartOfAccountController::class, 'create'])->name('create');
        Route::post('/',           [ChartOfAccountController::class, 'store'])->name('store');
        Route::get('/{coa}/edit',  [ChartOfAccountController::class, 'edit'])->name('edit');
        Route::put('/{coa}',       [ChartOfAccountController::class, 'update'])->name('update');
        Route::delete('/{coa}',    [ChartOfAccountController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('rekening')->name('rekening.')->group(function () {
        Route::get('/',                              [AsesorRekeningController::class, 'bendaharaIndex'])->name('index');
        Route::get('/{asesor}',                      [AsesorRekeningController::class, 'bendaharaShow'])->name('show');
        Route::post('/{asesor}',                     [AsesorRekeningController::class, 'bendaharaStore'])->name('store');
        Route::put('/{asesor}/{rekening}',           [AsesorRekeningController::class, 'bendaharaUpdate'])->name('update');
        Route::delete('/{asesor}/{rekening}',        [AsesorRekeningController::class, 'bendaharaDestroy'])->name('destroy');
    });

    Route::prefix('tarif-honor')->name('tarif-honor.')->group(function () {
        Route::get('/',                                    [TarifHonorController::class, 'index'])->name('index');
        Route::get('/{skema}/tiers',                       [TarifHonorController::class, 'tiersForSkema'])->name('tiers');
        Route::post('/{skema}/tiers',                      [TarifHonorController::class, 'store'])->name('tiers.store');
        Route::put('/{skema}/tiers/{tier}',                [TarifHonorController::class, 'update'])->name('tiers.update');
        Route::delete('/{skema}/tiers/{tier}',             [TarifHonorController::class, 'destroy'])->name('tiers.destroy');
    });

    Route::prefix('pendapatan-luar')->name('pendapatan-luar.')->group(function () {
        Route::get('/',              [PendapatanLuarController::class, 'index'])->name('index');
        Route::post('/',             [PendapatanLuarController::class, 'store'])->name('store');
        Route::put('/{pendapatanLuar}',     [PendapatanLuarController::class, 'update'])->name('update');
        Route::delete('/{pendapatanLuar}',  [PendapatanLuarController::class, 'destroy'])->name('destroy');
        Route::get('/{pendapatanLuar}/bukti', [PendapatanLuarController::class, 'downloadBukti'])->name('bukti');
        Route::get('/{pendapatanLuar}/invoice',  [\App\Http\Controllers\Bendahara\PendapatanLuarInvoiceController::class, 'edit'])->name('invoice.edit');
        Route::put('/{pendapatanLuar}/invoice',  [\App\Http\Controllers\Bendahara\PendapatanLuarInvoiceController::class, 'update'])->name('invoice.update');
        Route::get('/{pendapatanLuar}/invoice/pdf', [\App\Http\Controllers\Bendahara\PendapatanLuarInvoiceController::class, 'invoicePdf'])->name('invoice.pdf');
        Route::get('/{pendapatanLuar}/kwitansi', [\App\Http\Controllers\Bendahara\PendapatanLuarInvoiceController::class, 'kwitansiPdf'])->name('kwitansi.pdf');
    });

    Route::prefix('piutang-lainnya')->name('other-receivables.')->group(function () {
        Route::get('/',                    [OtherReceivableController::class, 'index'])->name('index');
        Route::post('/',                   [OtherReceivableController::class, 'store'])->name('store');
        Route::post('/{receivable}/lunas', [OtherReceivableController::class, 'markLunas'])->name('lunas');
        Route::delete('/{receivable}',     [OtherReceivableController::class, 'destroy'])->name('destroy');
        Route::get('/{receivable}/bukti',  [OtherReceivableController::class, 'downloadBukti'])->name('bukti');
    });
});

/*
|--------------------------------------------------------------------------
| Debug — HANYA aktif kalau APP_ENV=local
|--------------------------------------------------------------------------
| [SECURITY] Route /debug-paths, /debug-ba-parser, /debug-ba/{id},
| /debug-teori/{id}, /tmp-fix-bukti-default, /tmp-clear-cache, /test-route
| sudah DIHAPUS. Semuanya bisa diakses di production (sebagian tanpa auth).
| Kalau butuh debug, pakai file-based tinker di server.
*/

if (app()->isLocal()) {
    Route::middleware(['auth'])->prefix('debug')->name('debug.')->group(function () {
        Route::get('/journal',  [\App\Http\Controllers\Debug\JournalTestController::class, 'index'])->name('journal');
        Route::post('/journal', [\App\Http\Controllers\Debug\JournalTestController::class, 'test'])->name('journal.test');
    });
}