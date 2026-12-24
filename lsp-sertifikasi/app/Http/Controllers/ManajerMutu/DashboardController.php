<?php

namespace App\Http\Controllers\ManajerMutu;

use App\Http\Controllers\Controller;
use App\Models\DokumenManajerMutu;
use App\Services\RekapSurveilansService;

class DashboardController extends Controller
{
    public function index(RekapSurveilansService $rekap)
    {
        $jumlah = DokumenManajerMutu::selectRaw('jenis, COUNT(*) as total')
            ->groupBy('jenis')
            ->pluck('total', 'jenis');

        $berlaku = DokumenManajerMutu::where('status', DokumenManajerMutu::STATUS_BERLAKU)
            ->selectRaw('jenis, COUNT(*) as total')
            ->groupBy('jenis')
            ->pluck('total', 'jenis');

        $terbaru = DokumenManajerMutu::with('kategoriMaster')
            ->latest('created_at')
            ->latest('id')
            ->take(5)
            ->get();

        return view('manajer-mutu.dashboard', [
            'jenisList'  => DokumenManajerMutu::JENIS,
            'jumlah'     => $jumlah,
            'berlaku'    => $berlaku,
            'terbaru'    => $terbaru,
            'surveilans' => $rekap->progresSemua(),
        ]);
    }
}
