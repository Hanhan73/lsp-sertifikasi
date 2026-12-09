<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $logs = AuditLog::with(['user', 'impersonator'])
            ->when($request->filled('action'), fn($q) => $q->where('action', $request->action))
            ->when($request->filled('user_id'), fn($q) => $q->where(fn($w) => $w
                ->where('user_id', $request->user_id)->orWhere('impersonator_id', $request->user_id)))
            ->when($request->filled('dari'), fn($q) => $q->whereDate('created_at', '>=', $request->dari))
            ->when($request->filled('sampai'), fn($q) => $q->whereDate('created_at', '<=', $request->sampai))
            ->when($request->filled('q'), fn($q) => $q->where('description', 'like', '%' . trim($request->q) . '%'))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        $pelaku = User::whereIn('id', AuditLog::select('user_id')->whereNotNull('user_id')
                ->union(AuditLog::select('impersonator_id')->whereNotNull('impersonator_id')))
            ->orderBy('name')->get(['id', 'name', 'email']);

        return view('super-admin.audit.index', [
            'logs'    => $logs,
            'actions' => AuditLog::ACTIONS,
            'pelaku'  => $pelaku,
        ]);
    }
}
