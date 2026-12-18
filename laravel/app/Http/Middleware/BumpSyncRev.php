<?php

namespace App\Http\Middleware;

use App\Support\SyncRev;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Setelah penulisan API yang berhasil (POST/PUT/PATCH/DELETE), naikkan nomor revisi data supaya semua klien mengambil data baru. */
class BumpSyncRev
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe() && $response->getStatusCode() < 400) {
            SyncRev::bump();
        }

        return $response;
    }
}
