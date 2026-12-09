<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class AuditLogger
{
    /**
     * Catat aksi. Dipanggil SETELAH aksi berhasil; kegagalan menulis log
     * tidak pernah menggagalkan aksi utama.
     */
    public static function log(string $action, ?Model $subject = null, string $description = '', array $properties = []): void
    {
        try {
            $request = request();

            AuditLog::create([
                'user_id'         => auth()->id(),
                'impersonator_id' => session('impersonate_original_id'),
                'action'          => $action,
                'subject_type'    => $subject ? $subject->getMorphClass() : null,
                'subject_id'      => $subject?->getKey(),
                'description'     => mb_substr($description, 0, 500),
                'properties'      => $properties ?: null,
                'ip'              => $request?->ip(),
            ]);
        } catch (\Throwable $e) {
            Log::error("[AuditLogger] gagal mencatat {$action}: " . $e->getMessage());
        }
    }
}
