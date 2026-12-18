<?php

namespace App\Http\Controllers;

use App\Models\WorkOrder;
use App\Services\AuditService;
use App\Services\SapClient;
use App\Services\WorkOrderService;
use App\Support\SyncRev;
use App\Support\Viber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WorkOrderController extends Controller
{
    public function __construct(private WorkOrderService $svc)
    {
    }

    private function job(WorkOrder $w, int $status = 200): JsonResponse
    {
        return response()->json(['ok' => true, 'job' => $this->svc->forViewer($this->svc->present($w), request()->user())], $status);
    }

    private function check(Request $r, array $rules): array
    {
        return $r->validate($rules, Viber::MESSAGES, Viber::ATTRIBUTES);
    }

    /** GET /api/work-orders?date=YYYY-MM-DD  (tanpa date = semua). Aturan tampil = Store.visibleOn(). */
    public function index(Request $r): JsonResponse
    {
        $this->check($r, ['date' => 'nullable|date_format:Y-m-d']);
        $date = $r->query('date');

        // Satu salinan cache untuk SEMUA pengguna (per revisi data). Leader hanya disaring di PHP (murah),
        // jadi perubahan satu orang tidak membuat tiap leader menjalankan query berat sendiri-sendiri.
        $all = SyncRev::remember('wo', 'all|' . ($date ?: '-'), function () use ($date) {
            $q = WorkOrder::withoutGlobalScopes()->with('employees')->orderByDesc('id');
            if ($date) {
                $q->where(function ($w) use ($date) {
                    $w->where('job_date', $date)
                        ->orWhere(fn ($x) => $x->whereIn('status', ['On progress', 'Planning'])->where('job_date', '<', $date))
                        ->orWhere(fn ($x) => $x->where('status', 'Done')->where('done_date', $date));
                });
            }
            $rows = $q->get();

            return ['jobs' => $rows->map(fn ($w) => $this->svc->present($w))->values()->all(), 'owners' => $rows->pluck('user_id')->values()->all()];
        });

        $jobs = $all['jobs'];
        if ($r->user()->role === 'leader') {
            $uid = $r->user()->id;
            $jobs = array_values(array_filter($jobs, fn ($j, $i) => ($all['owners'][$i] ?? null) === $uid, ARRAY_FILTER_USE_BOTH));
        }

        $viewer = $r->user();
        $jobs = array_map(fn ($j) => $this->svc->forViewer($j, $viewer), $jobs);

        return response()->json(['ok' => true, 'jobs' => $jobs]);
    }

    /** GET /api/work-orders/next-manual : nomor MAN_ berikutnya, dihitung dari SEMUA pekerjaan (bukan hanya milik leader ini). */
    public function nextManual(): JsonResponse
    {
        return response()->json(['ok' => true, 'prod' => $this->svc->nextManualProd()]);
    }

    public function store(Request $r): JsonResponse
    {
        if ($r->user()->role === 'public') {
            return response()->json(['ok' => false, 'error' => 'Akun Karyawan tidak bisa menambah pekerjaan. Hubungi Leader.'], 403);
        }

        $data = $this->check($r, [
            'prod'     => 'nullable|string|max:50',
            'work'     => 'required|string|max:150',
            'proses'   => ['required', Rule::in(Viber::PROSES)],
            'material' => 'nullable|string|max:50',
            'desc'     => 'nullable|string|max:255',
            'so'       => 'nullable|string|max:50',
            'qty'      => 'nullable|string|max:30',
            'target'   => 'nullable|integer|between:0,100',
            'team'     => 'nullable|array|max:50',
            'picklist'     => 'nullable|string|max:50',
            'detailLoaded' => 'nullable|boolean',
            'pjk'      => 'nullable|boolean',
        ]);

        return $this->job($this->svc->create($data, $r->user()), 201);
    }

    public function progress(Request $r, string $prod): JsonResponse
    {
        $d = $this->check($r, [
            'value'  => 'required|integer|between:0,100',
            'reason' => 'nullable|string|max:500',
            'issue'  => ['nullable', Rule::in(Viber::MASALAH)],
        ]);

        return $this->job($this->svc->setProgress($prod, (int) $d['value'], $d['reason'] ?? null, $d['issue'] ?? null, $r->user()));
    }

    public function hold(Request $r, string $prod): JsonResponse
    {
        $d = $this->check($r, [
            'status' => ['required', Rule::in(['Pending', 'Cancel'])],
            'issue'  => ['required', Rule::in(Viber::MASALAH)],
            'reason' => 'required|string|max:500',
        ]);

        return $this->job($this->svc->hold($prod, $d['status'], $d['issue'], $d['reason'], $r->user()));
    }

    /* ---- khusus Leader (role leader) ---- */

    public function reactivate(Request $r, string $prod): JsonResponse
    {
        $d = $this->check($r, ['reason' => 'nullable|string|max:500']);

        return $this->job($this->svc->reactivate($prod, $d['reason'] ?? null, $r->user()));
    }

    public function pjk(Request $r, string $prod): JsonResponse
    {
        $d = $this->check($r, [
            'on'     => 'required|boolean',
            'issue'  => ['nullable', Rule::in(Viber::MASALAH)],
            'reason' => 'nullable|string|max:500',
        ]);

        return $this->job($this->svc->setPjk($prod, (bool) $d['on'], $d['issue'] ?? null, $d['reason'] ?? null, $r->user()));
    }

    public function target(Request $r, string $prod): JsonResponse
    {
        $d = $this->check($r, ['value' => 'present|nullable|integer|between:0,100']);

        return $this->job($this->svc->setTarget($prod, $d['value'] === null ? null : (int) $d['value']));
    }

    public function update(Request $r, string $prod): JsonResponse
    {
        $d = $this->check($r, [
            'work'     => 'required|string|max:150',
            'proses'   => ['nullable', Rule::in(Viber::PROSES)],
            'desc'     => 'nullable|string|max:255',
            'material' => 'nullable|string|max:50',
            'so'       => 'nullable|string|max:50',
            'qty'      => 'nullable|string|max:30',
        ]);

        return $this->job($this->svc->update($prod, $d, $r->user()));
    }

    /** POST /api/work-orders/{prod}/detail : tombol "Tampilkan detail" (ambil detail dari SAP, simpan di database). */
    public function detail(Request $r, string $prod): JsonResponse
    {
        if (! app(SapClient::class)->configured()) {
            return response()->json(['ok' => false, 'code' => 'not_configured', 'error' => 'Koneksi SAP belum diisi di server (.env).'], 503);
        }

        $w = $this->svc->loadDetail($prod, $r->user(), app(SapClient::class));
        AuditService::record('sap_detail', "Ambil detail SAP untuk Picklist {$w->kode}.", $r->user(), 'work_order', $w->kode);

        return $this->job($w);
    }

    /** POST /api/work-orders/{prod}/link : edit picklist (ganti Prod. Order dengan hasil scan picklist). */
    public function link(Request $r, string $prod): JsonResponse
    {
        $d = $this->check($r, [
            'prod'         => 'required|string|max:50',
            'picklist'     => 'nullable|string|max:50',
            'detailLoaded' => 'nullable|boolean',
            'material'     => 'nullable|string|max:50',
            'desc'         => 'nullable|string|max:255',
            'so'           => 'nullable|string|max:50',
            'qty'          => 'nullable|string|max:30',
            'work'         => 'nullable|string|max:150',
        ]);

        return $this->job($this->svc->link($prod, $d, $r->user()));
    }

    public function addMember(Request $r, string $prod): JsonResponse
    {
        $d = $this->check($r, ['nik' => 'required|string|max:30']);

        return $this->job($this->svc->addMember($prod, $d['nik']));
    }

    public function removeMember(string $prod, string $nik): JsonResponse
    {
        return $this->job($this->svc->removeMember($prod, $nik));
    }
}
