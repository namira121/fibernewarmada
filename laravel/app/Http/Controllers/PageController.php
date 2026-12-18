<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Menyajikan halaman (view Blade di resources/views/pages).
 * Halaman Leader/Public/Admin ada di balik middleware auth + role (lihat routes/web.php).
 */
class PageController extends Controller
{
    /** Halaman tabel work order per proses: slug di alamat => nama proses (sama dengan kolom work_orders.proses). */
    public const PROSES = [
        'full'      => 'Semua',
        'rangka'    => 'Rangka',
        'cetak'     => 'Cetak',
        'cutting'   => 'Cutting & Pembenahan',
        'setting'   => 'Setting & Cropping',
        'finishing' => 'Finishing',
        'moulding'  => 'Moulding',
        'repair'    => 'Repair',
    ];

    public function home()
    {
        $user = Auth::user();

        return redirect($user ? AuthController::HOME[$user->role] : '/login');
    }

    public function login()
    {
        return $this->page('pages.login');
    }

    public function leader(string $page)
    {
        return $this->page('pages.leader.' . $page);
    }

    public function leaderWo(string $slug)
    {
        return $this->wo('pages.leader.wo', $slug);
    }

    public function pubWo(string $slug)
    {
        return $this->wo('pages.public.wo', $slug);
    }

    public function pub(string $page)
    {
        return $this->page('pages.public.' . $page);
    }

    public function admin(string $page)
    {
        return $this->page('pages.admin.' . $page);
    }

    /** Alamat lama (.html) diarahkan ke alamat baru; query string (mis. ?link=...) ikut dibawa. */
    public function legacy(Request $request, string $to)
    {
        $query = $request->getQueryString();

        return redirect($to . ($query ? '?' . $query : ''));
    }

    private function wo(string $view, string $slug)
    {
        abort_unless(isset(self::PROSES[$slug]), 404);
        $label = self::PROSES[$slug];

        // 'Full' = semua proses (tanpa filter)
        return $this->page($view, ['slug' => $slug, 'label' => $label, 'proc' => $slug === 'full' ? '' : $label]);
    }

    private function page(string $view, array $data = [])
    {
        abort_unless(view()->exists($view), 404);

        // tidak disimpan di cache browser: status login & data selalu dari server
        return response()->view($view, $data)->header('Cache-Control', 'no-store');
    }
}
