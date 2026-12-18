<?php

namespace App\Http\Controllers;

use App\Models\WorkOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ExportController extends Controller
{
    /**
     * POST /api/export/plan
     * Body: { date: 'YYYY-MM-DD'|'', jobs: [{ prod: '...' }, ...] }
     *
     * Dipanggil LeaderTools.exportPlan() dari dashboard dan riwayat. Daftar Prod. Order
     * diambil dari baris yang sedang tampil; datanya dibaca ulang dari database.
     * Hasil: lembar "Plan Karyawan" mengikuti kertas plan harian (No / Nama / Pekerjaan / Jumlah / Keterangan),
     * dikelompokkan: 1 orang banyak pekerjaan = nama satu, pekerjaan berderet; banyak orang 1 pekerjaan = nama berderet, pekerjaan & jumlah satu.
     */
    public function plan(Request $request)
    {
        $data = $request->validate([
            'date'        => ['nullable', 'date_format:Y-m-d'],
            'jobs'        => ['required', 'array', 'min:1', 'max:2000'],
            'jobs.*.prod' => ['required', 'string', 'max:50'],
        ], [
            'jobs.required' => 'Tidak ada pekerjaan untuk di-export.',
            'jobs.min'      => 'Tidak ada pekerjaan untuk di-export.',
            'jobs.max'      => 'Terlalu banyak pekerjaan. Persempit filter dulu.',
        ]);

        $prods  = collect($data['jobs'])->pluck('prod')->unique()->values();
        $orders = WorkOrder::with('employees')->whereIn('kode', $prods)->orderBy('kode')->get();

        // Kelompok = sekumpulan orang & pekerjaan yang saling terhubung (union-find), seperti blok pada kertas plan harian:
        //  - 1 orang banyak pekerjaan  -> nama satu baris (digabung), pekerjaan & jumlah berderet ke bawah;
        //  - banyak orang 1 pekerjaan  -> nama berderet atas-bawah, pekerjaan & jumlah satu (digabung).
        $parent = [];
        $find = function (string $x) use (&$parent, &$find) {
            while (($parent[$x] ?? $x) !== $x) {
                $parent[$x] = $parent[$parent[$x]] ?? $parent[$x];
                $x = $parent[$x];
            }

            return $x;
        };
        $union = function (string $a, string $b) use (&$parent, $find) {
            $parent[$a] = $parent[$a] ?? $a;
            $parent[$b] = $parent[$b] ?? $b;
            $ra = $find($a);
            $rb = $find($b);
            if ($ra !== $rb) {
                $parent[$rb] = $ra;
            }
        };

        $jobsById = [];
        $peopleByNik = [];
        $noTeam = [];
        foreach ($orders as $w) {
            $job = ['work' => (string) $w->work, 'qty' => (string) $w->qty, 'team' => []];
            if ($w->employees->isEmpty()) {
                $noTeam[] = $job;
                continue;
            }
            $jk = 'j' . $w->id;
            $parent[$jk] = $parent[$jk] ?? $jk;
            foreach ($w->employees as $e) {
                $pk = 'p' . $e->nik;
                $peopleByNik[$pk] = $e->name;
                $job['team'][] = $e->name;
                $union($jk, $pk);
            }
            $jobsById[$jk] = $job;
        }

        $groups = [];
        foreach ($jobsById as $jk => $job) {
            $groups[$find($jk)]['jobs'][] = $job;
        }
        foreach ($peopleByNik as $pk => $name) {
            $groups[$find($pk)]['people'][$pk] = $name;
        }
        $blocks = [];
        foreach ($groups as $g) {
            $people = array_values($g['people'] ?? []);
            usort($people, 'strcasecmp');
            $jobs = $g['jobs'] ?? [];
            foreach ($jobs as &$j) {
                usort($j['team'], 'strcasecmp');
            }
            unset($j);
            $blocks[] = ['people' => $people, 'jobs' => $jobs];
        }
        // urut berdasarkan nama orang pertama di tiap kelompok
        usort($blocks, fn ($x, $y) => strcasecmp($x['people'][0] ?? '', $y['people'][0] ?? ''));
        if ($noTeam) {
            $blocks[] = ['people' => [], 'jobs' => $noTeam, 'noTeam' => true];
        }

        $spreadsheet = $this->build($blocks, $data['date'] ?? '', $request->user()->role === 'leader' ? $request->user()->name : '');

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'plan-karyawan.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** Rentang tinggi per item di dalam kelompok setinggi $rows baris: item ke-i satu baris, item terakhir meregang sampai bawah. */
    private function spans(int $count, int $rows): array
    {
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = [$i, $i === $count - 1 ? $rows - 1 : $i];
        }

        return $out;
    }

    private function build(array $blocks, string $date, string $leader = ''): Spreadsheet
    {
        $ss = new Spreadsheet();
        $sh = $ss->getActiveSheet();
        $sh->setTitle('Plan Karyawan');

        $str = fn (string $cell, string $v) => $sh->setCellValueExplicit($cell, $v, DataType::TYPE_STRING);

        $hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $d = $date !== '' ? Carbon::createFromFormat('Y-m-d', $date) : null;

        // judul seperti kertas plan harian
        $str('A1', 'PLAN LAPORAN HARIAN KERJA FIBER');
        $sh->mergeCells('A1:E1');
        $sh->getStyle('A1')->applyFromArray(['font' => ['bold' => true, 'size' => 16], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
        $str('A2', 'Hari      : ' . ($d ? $hari[(int) $d->format('w')] : '-'));
        $str('A3', 'Tanggal : ' . ($d ? (int) $d->format('j') . ' ' . $bulan[(int) $d->format('n')] . ' ' . $d->format('Y') : 'Semua tanggal'));
        if ($leader !== '') {
            $str('D2', 'Leader : ' . $leader);
        }
        $sh->getStyle('A2:E3')->getFont()->setBold(true);

        // header tabel (baris 4)
        foreach (['A' => 'No', 'B' => 'Nama', 'C' => 'Pekerjaan', 'D' => 'Jumlah', 'E' => 'Keterangan'] as $col => $label) {
            $str($col . '4', $label);
        }
        $sh->getStyle('A4:E4')->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F3A5F']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sh->getRowDimension(4)->setRowHeight(22);

        $r = 5;
        $no = 1;
        foreach ($blocks as $bi => $b) {
            $people = $b['people'];
            $jobs   = $b['jobs'];
            $P = count($people);
            $J = count($jobs);
            $N = max(1, $P, $J);
            $start = $r;
            $end = $r + $N - 1;

            // kolom No & Nama: satu baris per orang (orang terakhir meregang); 1 orang = satu sel digabung setinggi kelompok
            if ($P === 0) {
                $str("B{$start}", '(belum ada tim)');
                if ($end > $start) {
                    $sh->mergeCells("A{$start}:A{$end}");
                    $sh->mergeCells("B{$start}:B{$end}");
                }
            } else {
                foreach ($this->spans($P, $N) as [$i, $to]) {
                    $sh->setCellValueExplicit('A' . ($start + $i), $no++, DataType::TYPE_NUMERIC);
                    $str('B' . ($start + $i), $people[$i]);
                    if ($to > $i) {
                        $sh->mergeCells('A' . ($start + $i) . ':A' . ($start + $to));
                        $sh->mergeCells('B' . ($start + $i) . ':B' . ($start + $to));
                    }
                }
            }

            // kolom Pekerjaan, Jumlah, Keterangan: satu baris per pekerjaan (terakhir meregang); 1 pekerjaan = satu sel digabung
            // Keterangan otomatis hanya diisi bila kelompoknya campuran (banyak orang & banyak pekerjaan), supaya jelas siapa mengerjakan apa.
            $mixed = $P > 1 && $J > 1;
            foreach ($this->spans($J, $N) as [$i, $to]) {
                $row = $start + $i;
                $str("C{$row}", $jobs[$i]['work']);
                $str("D{$row}", $jobs[$i]['qty']);
                if ($mixed && $jobs[$i]['team']) {
                    $str("E{$row}", 'Tim: ' . implode(', ', $jobs[$i]['team']));
                }
                if ($to > $i) {
                    foreach (['C', 'D', 'E'] as $col) {
                        $sh->mergeCells("{$col}{$row}:{$col}" . ($start + $to));
                    }
                }
            }

            // garis: tipis di dalam kelompok, TEBAL di sekeliling kelompok
            $sh->getStyle("A{$start}:E{$end}")->applyFromArray([
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '808080']],
                    'outline'    => ['borderStyle' => Border::BORDER_THICK, 'color' => ['rgb' => '000000']],
                ],
            ]);
            $sh->getStyle("A{$start}:B{$end}")->getFont()->setBold(true);
            $r = $end + 1;
        }
        $last = max($r - 1, 5);

        $body = $sh->getStyle("A5:E{$last}");
        $body->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $sh->getStyle("A5:A{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sh->getStyle("D5:D{$last}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        foreach (['A' => 6, 'B' => 30, 'C' => 52, 'D' => 12, 'E' => 26] as $col => $w) {
            $sh->getColumnDimension($col)->setWidth($w);
        }
        $sh->freezePane('A5');

        // siap print: A4 portrait, muat 1 halaman lebar, header tabel diulang
        $sh->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
        $sh->getPageSetup()->setFitToWidth(1)->setFitToHeight(0);
        $sh->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(4, 4);
        $sh->getPageMargins()->setLeft(0.4)->setRight(0.4);

        return $ss;
    }
}
