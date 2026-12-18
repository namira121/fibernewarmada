<?php

namespace App\Http\Controllers;

use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use App\Services\WorkOrderService;
use App\Support\SyncRev;
use App\Support\Viber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogController extends Controller
{
    public function __construct(private WorkOrderService $svc)
    {
    }

    /** GET /api/logs?date=YYYY-MM-DD&prod=...&limit=...  (terbaru dulu, seperti Store.log()) */
    public function index(Request $r): JsonResponse
    {
        $d = $r->validate([
            'date'  => 'nullable|date_format:Y-m-d',
            'prod'  => 'nullable|string|max:50',
            'limit' => 'nullable|integer|between:1,2000',
        ], Viber::MESSAGES, Viber::ATTRIBUTES);

        $leader = $r->user()->role === 'leader';
        // Satu cache untuk semua pengguna; leader disaring di PHP berdasarkan pemilik pekerjaan.
        $needAll = ! ($leader && empty($d['prod']));
        $all = ! $needAll ? ['log' => [], 'owners' => []] : SyncRev::remember('log', json_encode($d), function () use ($d) {
            $q = WorkOrderLog::query()
                ->leftJoin('work_orders as wo', 'wo.id', '=', 'work_order_logs.work_order_id')
                ->select('work_order_logs.*', 'wo.user_id as owner_id')
                ->orderByDesc('work_order_logs.logged_at')->orderByDesc('work_order_logs.id');
            if (! empty($d['date'])) {
                $q->whereBetween('work_order_logs.logged_at', [$d['date'] . ' 00:00:00', $d['date'] . ' 23:59:59']);
            }
            if (! empty($d['prod'])) {
                $q->where('work_order_logs.prod_order', $d['prod']);
            }
            $rows = $q->limit((int) ($d['limit'] ?? 1000))->get();

            return ['log' => $rows->map(fn ($l) => $this->svc->presentLog($l))->values()->all(), 'owners' => $rows->pluck('owner_id')->values()->all()];
        });

        $log = $all['log'];
        if ($leader && empty($d['prod'])) {
            // Daftar riwayat penuh (halaman Riwayat): batas 'limit' harus berlaku pada riwayat milik leader itu sendiri,
            // jadi dihitung per leader. (Dashboard tidak memakai ini lagi; ia hanya meminta riwayat per pekerjaan.)
            $log = SyncRev::remember('logu', 'u' . $r->user()->id . '|' . json_encode($d), function () use ($d) {
                $q = WorkOrderLog::orderByDesc('logged_at')->orderByDesc('id')->whereIn('work_order_id', WorkOrder::select('id'));
                if (! empty($d['date'])) {
                    $q->whereBetween('logged_at', [$d['date'] . ' 00:00:00', $d['date'] . ' 23:59:59']);
                }

                return $q->limit((int) ($d['limit'] ?? 1000))->get()->map(fn ($l) => $this->svc->presentLog($l))->values()->all();
            });
        } elseif ($leader) {
            $uid = $r->user()->id;
            $log = array_values(array_filter($log, fn ($l, $i) => ($all['owners'][$i] ?? null) === $uid, ARRAY_FILTER_USE_BOTH));
        }

        return response()->json(['ok' => true, 'log' => $this->svc->logsForViewer($log, $r->user())]);
    }
}
