<?php

namespace App\Http\Controllers;

use App\Support\SyncRev;
use Illuminate\Http\JsonResponse;

class SyncController extends Controller
{
    /** GET /api/sync : nomor revisi data. Tanpa sesi & tanpa query database, jadi sangat murah dipanggil berkala oleh banyak orang. */
    public function rev(): JsonResponse
    {
        return response()->json(['ok' => true, 'rev' => SyncRev::current()])
            ->header('Cache-Control', 'no-store');
    }
}
