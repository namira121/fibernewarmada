<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;

class AuditService
{
    public const ACTIONS = [
        'login'                => 'Masuk',
        'login_failed'         => 'Gagal masuk',
        'login_blocked'        => 'Masuk diblokir',
        'logout'               => 'Keluar',
        'user_create'          => 'Buat akun',
        'user_update'          => 'Ubah akun',
        'user_password_reset'  => 'Atur ulang kata sandi',
        'user_force_logout'    => 'Paksa keluar',
        'user_delete'          => 'Hapus akun',
        'work_order_delete'    => 'Hapus pekerjaan',
        'picklist_delete'      => 'Hapus picklist',
        'sap_detail'           => 'Ambil detail SAP',
        // log lama (fitur Integrasi SAP yang sudah dihapus), tetap ditampilkan rapi di Log Aktivitas
        'sap_settings_update'  => 'Ubah pengaturan SAP (lama)',
        'sap_test'             => 'Tes koneksi SAP (lama)',
        'sap_sync'             => 'Sinkron SAP (lama)',
    ];

    /** Catat satu aktivitas. Kegagalan mencatat tidak boleh mengganggu proses utama. */
    public static function record(
        string $action,
        string $description = '',
        ?User $actor = null,
        ?string $targetType = null,
        ?string $targetId = null,
        ?string $nik = null,
    ): void {
        try {
            $req = request();

            AuditLog::create([
                'occurred_at' => now(),
                'user_id'     => $actor?->id,
                'nik'         => $actor?->nik ?? $nik,
                'user_name'   => $actor?->name,
                'role'        => $actor?->role,
                'action'      => $action,
                'description' => mb_substr($description, 0, 500),
                'target_type' => $targetType,
                'target_id'   => $targetId !== null ? mb_substr($targetId, 0, 100) : null,
                'ip_address'  => $req?->ip(),
                'user_agent'  => $req ? mb_substr((string) $req->userAgent(), 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
