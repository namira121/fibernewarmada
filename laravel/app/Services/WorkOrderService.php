<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use App\Support\ProdCode;
use App\Support\Viber;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Aturan bisnis pekerjaan = terjemahan 1:1 dari assets/store.js (versi tanpa backend).
 * Setiap perubahan status ditulis ke work_order_logs dalam transaksi yang sama.
 */
class WorkOrderService
{
    /* ---------------- bentuk data untuk frontend (sama dengan store.js lama) ---------------- */

    public function present(WorkOrder $w): array
    {
        $w->loadMissing('employees');

        $job = [
            'prod'     => $w->kode,   // pengenal unik pekerjaan = isi barcode lembar (mis. 4002-100)
            'prodOrder' => $w->prod_order,
            'kodeProses' => $w->kode_proses,
            'date'     => $w->job_date?->format('Y-m-d'),
            'material' => $w->material,
            'desc'     => $w->description,
            'work'     => $w->work,
            'so'       => $w->so_number,
            'qty'      => $w->qty,
            'proses'   => $w->proses ?: '',
            'team'     => $w->employees->map(fn ($e) => ['id' => $e->nik, 'name' => $e->name])->values()->all(),
            'progress' => $w->progress,
            'status'   => $w->status,
            'target'   => $w->target,
            'locked'   => (bool) $w->progress_locked,
            'pjk'      => (bool) $w->pjk,
        ];

        if ($w->pjk && $w->pjk_issue) {
            $job['pjkIssue'] = $w->pjk_issue;
            $job['pjkReason'] = $w->pjk_reason;
        }

        if ($w->done_date) {
            $job['doneDate'] = $w->done_date->format('Y-m-d');
        }
        if ($w->detail_loaded === false) {
            $job['detailLoaded'] = false;   // hasil scan: detail belum diambil dari SAP
        }
        if ($w->hold_time) {
            $job['holdTime'] = substr($w->hold_time, 0, 5);
        }
        foreach (['issue' => $w->issue, 'reason' => $w->reason, 'holdBy' => $w->hold_by, 'picklist' => $w->picklist_no] as $k => $v) {
            if ($v !== null && $v !== '') {
                $job[$k] = $v;
            }
        }

        return $job;
    }

    /** PJK hanya untuk Leader / Admin Utama: buang penandanya dari data yang dikirim ke Karyawan (role public). */
    public function forViewer(array $job, ?User $u): array
    {
        if ($u && $u->role === 'public') {
            unset($job['pjk'], $job['pjkIssue'], $job['pjkReason']);
        }

        return $job;
    }

    /** Sama untuk riwayat: entri PJK tidak dikirim ke Karyawan. */
    public function logsForViewer(array $logs, ?User $u): array
    {
        if (! $u || $u->role !== 'public') {
            return $logs;
        }

        return array_values(array_filter($logs, fn ($l) => ! in_array($l['kind'] ?? null, ['pjk', 'pjk_off'], true)));
    }

    public function presentLog(WorkOrderLog $l): array
    {
        $row = [
            'ts'       => $l->logged_at->getTimestamp() * 1000,
            'date'     => $l->logged_at->format('Y-m-d'),
            'time'     => $l->logged_at->format('H:i'),
            'prod'     => $l->prod_order,
            'material' => $l->material,
            'work'     => $l->work,
            'so'       => $l->so_number,
            'from'     => $l->from_status ?? '—',
            'to'       => $l->to_status,
            'issue'    => $l->issue ?? '',
            'reason'   => $l->reason ?? '',
            'progress' => $l->progress,
            'by'       => $l->by_name,
            'role'     => $l->role,
        ];
        if ($l->kind) {
            $row['kind'] = $l->kind;
        }
        if ($l->kind === 'target' && $l->target !== null) {
            $row['target'] = $l->target;   // target plan saat itu (untuk entri "belum mencapai target")
        }

        return $row;
    }

    /* ---------------- helper ---------------- */

    private function today(): string
    {
        return now()->toDateString();
    }

    private function actor(User $u): string
    {
        return $u->name ?: $u->nik;
    }

    private function find(string $prod, bool $lock = true): WorkOrder
    {
        $q = WorkOrder::where('kode', $prod);
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->first() ?? throw new BusinessRuleException('Pekerjaan tidak ditemukan.', 404);
    }

    private function log(WorkOrder $w, ?string $from, string $to, User $u, array $extra = []): void
    {
        WorkOrderLog::create(array_merge([
            'work_order_id' => $w->id,
            'prod_order'    => $w->kode,   // di riwayat, kolom ini menyimpan kode unik pekerjaan
            'logged_at'     => now(),
            'material'      => $w->material,
            'work'          => $w->work,
            'so_number'     => $w->so_number,
            'from_status'   => $from,
            'to_status'     => $to,
            'issue'         => null,
            'reason'        => null,
            'progress'      => $w->progress,
            'by_name'       => $this->actor($u),
            'role'          => $u->role === 'public' ? 'Public' : 'Leader',
        ], $extra));
    }

    private function qtyLabel(string $q): string
    {
        if (preg_match('/^\d+$/', $q)) {
            $n = (int) $q;

            return $n . ' pc' . ($n > 1 ? 's' : '');
        }

        return $q !== '' ? $q : '1 pc';
    }

    private function dash(?string $v): string
    {
        return ($v === null || $v === '') ? '-' : $v;
    }

    /* ---------------- aksi ---------------- */

    /** Tambah pekerjaan. Public selalu dapat nomor MAN_xxxx dari server; Leader boleh isi Prod. Order (hasil picklist). */
    public function create(array $data, User $u): WorkOrder
    {
        for ($try = 0; ; $try++) {
            try {
                return DB::transaction(fn () => $this->createOnce($data, $u));
            } catch (QueryException $e) {
                // 1062 = duplicate key (dua orang membuat MAN_ bersamaan) -> coba ulang
                $duplicate = ($e->errorInfo[1] ?? null) === 1062 || str_contains($e->getMessage(), 'UNIQUE constraint');
                if ($try >= 6 || ! $duplicate) {
                    throw $e;
                }
                usleep(random_int(20000, 120000));   // jeda acak supaya pembuat bersamaan tidak bentrok terus
            }
        }
    }

    private function createOnce(array $data, User $u): WorkOrder
    {
        $prod = $this->resolveProd($data['prod'] ?? null, $u);

        if ($dup = WorkOrder::withoutGlobalScopes()->where('kode', $prod)->first()) {
            if (preg_match('/^MAN_\d+$/', $prod)) {
                // Nomor MAN_ dibagi semua leader. Kalau sudah terpakai (mis. oleh leader lain), pakai nomor berikutnya.
                $prod = $this->nextManualProd();
            } else {
                $other = $u->role === 'leader' && $dup->user_id !== $u->id;
                throw new BusinessRuleException($other
                    ? "Picklist {$prod} sudah ditambahkan oleh Leader lain."
                    : "Picklist {$prod} sudah ada di daftar pekerjaan.");
            }
        }

        $niks = $this->resolveTeam($data['team'] ?? []);

        [$orderNo, $kodeProses] = ProdCode::split($prod);
        $w = WorkOrder::create([
            'prod_order'  => $orderNo,
            'kode'        => $prod,
            'kode_proses' => $kodeProses,
            'user_id'     => $u->id,
            'job_date'    => $this->today(),
            'material'    => trim((string) ($data['material'] ?? '')),
            'description' => trim((string) ($data['desc'] ?? '')),
            'work'        => trim((string) $data['work']),
            'so_number'   => trim((string) ($data['so'] ?? '')),
            'qty'         => trim((string) ($data['qty'] ?? '')) ?: '1 pc',
            'proses'      => ($data['proses'] ?? null) ?: null,
            'progress'    => 0,
            'status'      => 'Planning',
            'target'      => $data['target'] ?? null,
            'pjk'         => ! empty($data['pjk']),
            'picklist_no' => trim((string) ($data['picklist'] ?? '')) ?: null,
            'detail_loaded' => ! (array_key_exists('detailLoaded', $data) && $data['detailLoaded'] === false),
        ]);
        $w->employees()->attach($niks);

        $this->log($w, null, 'Planning', $u, ['reason' => 'Pekerjaan ditambahkan.']);
        if ($w->pjk) {
            // entri terpisah supaya bisa disembunyikan dari Karyawan (logsForViewer)
            $this->log($w, 'Planning', 'Planning', $u, ['kind' => 'pjk', 'reason' => 'Ditandai PJK saat pekerjaan ditambahkan.']);
        }

        return $w->load('employees');
    }

    private function resolveProd(?string $raw, User $u): string
    {
        $raw = trim((string) $raw);

        if ($u->role === 'public' || $raw === '') {
            return $this->nextManualProd();
        }
        if (preg_match('/^man/i', $raw)) {
            if (! preg_match('/^MAN_(\d{1,4})$/i', $raw, $m)) {
                throw new BusinessRuleException('Pekerjaan tanpa picklist memakai format MAN_0001.');
            }

            return 'MAN_' . str_pad($m[1], 4, '0', STR_PAD_LEFT);
        }

        return $raw;
    }

    public function nextManualProd(): string
    {
        // pola tetap (tanpa input pengguna), aman dari injeksi
        $max = (int) WorkOrder::withoutGlobalScopes()->whereRaw("prod_order REGEXP '^MAN_[0-9]+$'")
            ->selectRaw('MAX(CAST(SUBSTRING(prod_order, 5) AS UNSIGNED)) AS m')
            ->value('m');

        return 'MAN_' . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /** @return array<int,string> nik yang valid (sesuai tulisan di tabel employees) */
    private function resolveTeam(array $team): array
    {
        $want = collect($team)
            ->map(fn ($t) => is_array($t) ? ($t['id'] ?? $t['nik'] ?? null) : $t)
            ->filter(fn ($v) => is_string($v) && $v !== '')
            ->unique()->values();

        if ($want->isEmpty()) {
            return [];
        }

        $found = Employee::whereIn('nik', $want)->pluck('nik');
        $foundLower = $found->map(fn ($n) => mb_strtolower($n));
        $missing = $want->filter(fn ($n) => ! $foundLower->contains(mb_strtolower($n)));

        if ($missing->isNotEmpty()) {
            throw new BusinessRuleException('Karyawan tidak ditemukan: ' . $missing->implode(', '));
        }

        return $found->all();
    }

    /**
     * Simpan progres. Kalau nilainya di bawah target plan, jenis masalah (5M1E) dan alasan WAJIB diisi;
     * keduanya dicatat di riwayat sebagai entri kind = 'target' (tidak mengubah status pekerjaan).
     */
    public function setProgress(string $prod, int $value, ?string $reason, ?string $issue, User $u): WorkOrder
    {
        return DB::transaction(function () use ($prod, $value, $reason, $issue, $u) {
            $w = $this->find($prod);

            if ($w->isHeld()) {
                throw new BusinessRuleException('Pekerjaan sedang ' . mb_strtolower(Viber::statusLabel($w->status)) . '. Hanya Leader yang bisa mengaktifkan kembali.');
            }

            $isPublic = $u->role === 'public';
            if ($isPublic && $w->progress_locked) {
                // klik ganda / kirim ulang dengan nilai yang sama: anggap sukses, tanpa mengubah apa pun
                if ($w->progress === $value) {
                    return $w->load('employees');
                }
                throw new BusinessRuleException('Progres sudah diunggah dan terkunci. Hanya Leader atau Admin Utama yang bisa mengubahnya.', 403);
            }

            $short = $w->target !== null && $value < $w->target;
            $why = trim((string) $reason);
            if ($short && ! in_array($issue, Viber::MASALAH, true)) {
                throw new BusinessRuleException("Progres di bawah target {$w->target}%. Pilih jenis masalah terlebih dahulu.");
            }
            if ($short && $why === '') {
                throw new BusinessRuleException("Progres di bawah target {$w->target}%. Alasan wajib diisi.");
            }

            $from = $w->status;
            $w->progress = $value;
            if ($isPublic) {
                $w->progress_locked = true;   // upload karyawan = final; perubahan berikutnya lewat Leader
            }
            $w->status = Viber::statusFromProgress($value);
            $w->done_date = $w->status === 'Done' ? $this->today() : null;
            $w->save();

            if ($w->status !== $from || $short) {
                $this->log($w, $from, $w->status, $u, $short
                    ? ['kind' => 'target', 'issue' => $issue, 'reason' => $why, 'target' => $w->target]
                    : []);
            }

            return $w->load('employees');
        });
    }

    public function hold(string $prod, string $status, string $issue, ?string $reason, User $u): WorkOrder
    {
        return DB::transaction(function () use ($prod, $status, $issue, $reason, $u) {
            if (! in_array($status, ['Pending', 'Cancel'], true)) {
                throw new BusinessRuleException('Status tidak valid.');
            }
            if (! in_array($issue, Viber::MASALAH, true)) {
                throw new BusinessRuleException('Pilih jenis masalah terlebih dahulu.');
            }
            $why = trim((string) $reason);
            if ($why === '') {
                throw new BusinessRuleException('Alasan wajib diisi.');
            }

            $w = $this->find($prod);
            if ($w->isHeld()) {
                throw new BusinessRuleException('Pekerjaan sudah ' . mb_strtolower(Viber::statusLabel($w->status)) . '.');
            }
            if ($u->role === 'public' && $w->progress_locked) {
                throw new BusinessRuleException('Progres sudah diunggah dan terkunci. Hanya Leader atau Admin Utama yang bisa mengubahnya.', 403);
            }

            $from = $w->status;
            $w->status = $status;
            $w->issue = $issue;
            $w->reason = $why;
            $w->hold_time = now()->format('H:i:s');
            $w->hold_by = $this->actor($u);
            $w->done_date = null;
            $w->save();

            $this->log($w, $from, $status, $u, ['issue' => $issue, 'reason' => $why]);

            return $w->load('employees');
        });
    }

    /**
     * Leader / Admin Utama: jadikan pekerjaan PJK (kerja lembur) atau cabut PJK-nya.
     * Hanya penanda: status dan progres tidak berubah. Dijadikan PJK wajib disertai jenis masalah (5M1E) + alasan;
     * mencabut cukup dengan alasan opsional. Keduanya dicatat di riwayat (kind 'pjk' / 'pjk_off').
     */
    public function setPjk(string $prod, bool $on, ?string $issue, ?string $reason, User $u): WorkOrder
    {
        return DB::transaction(function () use ($prod, $on, $issue, $reason, $u) {
            $w = $this->find($prod);
            $why = trim((string) $reason);

            if ($on) {
                if ($w->pjk) {
                    throw new BusinessRuleException('Pekerjaan ini sudah PJK.');
                }
                if ($w->isHeld() || $w->status === 'Done') {
                    throw new BusinessRuleException('Pekerjaan yang ditunda, dibatalkan, atau selesai tidak bisa dijadikan PJK.');
                }
                if (! in_array($issue, Viber::MASALAH, true)) {
                    throw new BusinessRuleException('Pilih jenis masalah terlebih dahulu.');
                }
                if ($why === '') {
                    throw new BusinessRuleException('Alasan PJK wajib diisi.');
                }

                $w->pjk = true;
                $w->pjk_issue = $issue;
                $w->pjk_reason = $why;
                $w->save();

                $this->log($w, $w->status, $w->status, $u, ['kind' => 'pjk', 'issue' => $issue, 'reason' => $why]);
            } else {
                if (! $w->pjk) {
                    throw new BusinessRuleException('Pekerjaan ini bukan PJK.');
                }

                $w->pjk = false;
                $w->pjk_issue = null;
                $w->pjk_reason = null;
                $w->save();

                $this->log($w, $w->status, $w->status, $u, ['kind' => 'pjk_off', 'reason' => $why !== '' ? $why : null]);
            }

            return $w->load('employees');
        });
    }

    /** Leader: aktifkan kembali Pending/Cancel, atau Done (repair, progress kembali 0%). */
    public function reactivate(string $prod, ?string $reason, User $u): WorkOrder
    {
        return DB::transaction(function () use ($prod, $reason, $u) {
            $w = $this->find($prod);
            $wasDone = $w->status === 'Done';
            $why = trim((string) $reason);

            if (! $w->isHeld() && ! $wasDone) {
                throw new BusinessRuleException('Hanya pekerjaan yang ditunda, dibatalkan, atau selesai yang bisa diaktifkan kembali.');
            }
            if ($wasDone && $why === '') {
                throw new BusinessRuleException('Alasan diaktifkan kembali wajib diisi.');
            }

            $from = $w->status;
            $prevIssue = $w->issue ?? '';
            $prevReason = $w->reason ?? '';

            if ($wasDone) {
                $w->progress = 0;
            }
            $w->status = Viber::statusFromProgress($w->progress);
            if ($w->status !== 'On progress') {
                $w->job_date = $this->today();   // supaya muncul lagi di dashboard hari ini
            }
            $w->done_date = $w->status === 'Done' ? $this->today() : null;
            $w->progress_locked = false;   // siklus kerja baru: karyawan boleh upload lagi
            $w->issue = null;
            $w->reason = null;
            $w->hold_time = null;
            $w->hold_by = null;
            $w->save();

            $text = $wasDone
                ? 'Diaktifkan kembali untuk repair. Alasan: ' . $why
                : 'Diaktifkan kembali oleh Leader.' . ($why !== '' ? ' Alasan: ' . $why . '.' : '') . ' Alasan sebelumnya: ' . ($prevReason !== '' ? $prevReason : '-');

            $this->log($w, $from, $w->status, $u, ['issue' => $prevIssue !== '' ? $prevIssue : null, 'reason' => $text]);

            return $w->load('employees');
        });
    }

    /** Leader: target plan (%) atau null = tanpa target. Tidak dicatat di riwayat (sama seperti app lama). */
    public function setTarget(string $prod, ?int $value): WorkOrder
    {
        return DB::transaction(function () use ($prod, $value) {
            $w = $this->find($prod);
            $w->target = $value;
            $w->save();

            return $w->load('employees');
        });
    }

    /** Leader: edit tulisan pekerjaan. */
    public function update(string $prod, array $fields, User $u): WorkOrder
    {
        return DB::transaction(function () use ($prod, $fields, $u) {
            $w = $this->find($prod);

            $f = [
                'work'        => preg_replace('/\s+/', ' ', trim((string) ($fields['work'] ?? ''))),
                'description' => trim((string) ($fields['desc'] ?? '')),
                'material'    => trim((string) ($fields['material'] ?? '')),
                'so_number'   => trim((string) ($fields['so'] ?? '')),
                'qty'         => $this->qtyLabel(trim((string) ($fields['qty'] ?? ''))),
            ];
            if (! empty($fields['proses'])) {
                $f['proses'] = (string) $fields['proses'];
            }
            if ($f['work'] === '') {
                throw new BusinessRuleException('Pekerjaan wajib diisi.');
            }

            $names = ['work' => 'Pekerjaan', 'description' => 'Deskripsi', 'material' => 'No. Material', 'so_number' => 'No. SO', 'qty' => 'Jumlah', 'proses' => 'Proses'];
            $changes = [];
            foreach ($f as $k => $v) {
                $old = (string) ($w->{$k} ?? '');
                if ($old !== $v) {
                    $changes[] = "{$names[$k]}: \"{$this->dash($old)}\" → \"{$this->dash($v)}\"";
                }
            }
            if (! $changes) {
                throw new BusinessRuleException('Tidak ada perubahan.');
            }

            $w->fill($f)->save();
            $this->log($w, $w->status, $w->status, $u, ['kind' => 'edit', 'reason' => 'Data pekerjaan diedit. ' . implode('; ', $changes)]);

            return $w->load('employees');
        });
    }

    /**
     * Leader: tombol "Tampilkan detail". Tanya SAP untuk SATU Prod. Order, lalu simpan hasilnya di pekerjaan.
     * Panggilan ke SAP dilakukan di luar transaksi database supaya tidak mengunci baris saat menunggu SAP.
     */
    public function loadDetail(string $prod, User $u, SapClient $sap): WorkOrder
    {
        $w = $this->find($prod, false);
        $d = $sap->prodOrder($w->prod_order);

        return DB::transaction(function () use ($prod, $u, $d) {
            $w = $this->find($prod);

            if ($d['material'] !== '') {
                $w->material = $d['material'];
            }
            if ($d['desc'] !== '') {
                $w->description = $d['desc'];
            }
            if ($d['so'] !== '') {
                $w->so_number = $d['so'];
            }
            if ($d['qty'] !== '') {
                $w->qty = $this->qtyLabel($d['qty']);
            }
            // tulisan pekerjaan yang sudah diedit Leader tidak ditimpa
            if ($d['work'] !== '' && ($w->work === '' || $w->work === $w->kode)) {
                $w->work = $d['work'];
            }
            $w->detail_loaded = true;
            $w->save();

            $this->log($w, $w->status, $w->status, $u, ['kind' => 'detail', 'reason' => 'Detail diambil dari SAP.']);

            return $w->load('employees');
        });
    }

    /** Leader: "edit picklist" - Prod. Order pekerjaan diganti nomor dari picklist yang baru discan. */
    public function link(string $prod, array $pk, User $u): WorkOrder
    {
        return DB::transaction(function () use ($prod, $pk, $u) {
            $w = $this->find($prod);
            $np = trim((string) ($pk['prod'] ?? ''));

            if ($np === '') {
                throw new BusinessRuleException('Data picklist tidak valid.');
            }
            if (mb_strtolower($np) === mb_strtolower($w->kode)) {
                throw new BusinessRuleException('Picklist ini sama dengan Prod. Order pekerjaan ini.');
            }
            if (preg_match('/^man/i', $np)) {
                throw new BusinessRuleException('Prod. Order dari picklist tidak boleh berawalan MAN.');
            }
            if ($dup = WorkOrder::withoutGlobalScopes()->where('kode', $np)->first()) {
                throw new BusinessRuleException("Picklist {$np} sudah ada di beranda (status " . Viber::statusLabel($dup->status) . ').');
            }

            $old = $w->kode;
            $wasManual = (bool) preg_match('/^MAN_\d+$/i', $old);
            $str = fn (string $k) => trim((string) ($pk[$k] ?? ''));

            [$w->prod_order, $w->kode_proses] = ProdCode::split($np);
            $w->kode = $np;
            $w->picklist_no = $str('picklist') ?: null;
            if (array_key_exists('detailLoaded', $pk) && $pk['detailLoaded'] === false) {
                $w->detail_loaded = false;
            }
            $w->material = $str('material') ?: $w->material;
            $w->so_number = $str('so') ?: $w->so_number;
            $w->description = $str('desc') ?: $w->description;
            if ($str('qty') !== '') {
                $w->qty = $this->qtyLabel($str('qty'));
            }
            if (! $wasManual && $str('work') !== '') {
                $w->work = $str('work');
            } elseif ($w->work === '') {
                $w->work = $str('work') !== '' ? $str('work') : $np;
            }
            $w->save();

            // riwayat lama ikut pindah ke Prod. Order yang baru
            WorkOrderLog::where('work_order_id', $w->id)->update(['prod_order' => $np, 'material' => $w->material, 'so_number' => $w->so_number]);

            $this->log($w, $w->status, $w->status, $u, [
                'kind'   => 'link',
                'reason' => "Prod. Order diganti dari {$old} menjadi {$np} (edit picklist " . ($w->picklist_no ?: '-') . ').',
            ]);

            return $w->load('employees');
        });
    }

    public function addMember(string $prod, string $nik): WorkOrder
    {
        return DB::transaction(function () use ($prod, $nik) {
            $w = $this->find($prod);
            $emp = Employee::where('nik', $nik)->first() ?? throw new BusinessRuleException('Karyawan tidak ditemukan.', 404);

            if ($w->employees()->where('employees.nik', $emp->nik)->exists()) {
                throw new BusinessRuleException('Karyawan sudah ada di tim.');
            }
            $w->employees()->attach($emp->nik);

            return $w->load('employees');
        });
    }

    public function removeMember(string $prod, string $nik): WorkOrder
    {
        return DB::transaction(function () use ($prod, $nik) {
            $w = $this->find($prod);
            $w->employees()->detach($nik);

            return $w->load('employees');
        });
    }
}
