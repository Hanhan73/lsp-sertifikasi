<?php

namespace App\Http\Controllers\ManajerMutu;

use App\Http\Controllers\Controller;
use App\Models\DokumenManajerMutu;

class DashboardController extends Controller
{
    public function index()
    {
        $jumlah = DokumenManajerMutu::selectRaw('jenis, COUNT(*) as total')
            ->groupBy('jenis')
            ->pluck('total', 'jenis');

        $terbaru = DokumenManajerMutu::latest('created_at')
            ->latest('id')
            ->take(5)
            ->get();

        return view('manajer-mutu.dashboard', [
            'jenisList' => DokumenManajerMutu::JENIS,
            'jumlah'    => $jumlah,
            'terbaru'   => $terbaru,
        ]);
    }
}
