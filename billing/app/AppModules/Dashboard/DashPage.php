<?php

namespace App\AppModules\Dashboard;

use App\AppModules\AppPage;
use App\AppModules\Registry;
use App\Http\Controllers\Api\StaffApiController;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Basis halaman grup Dashboard: data diambil dengan MEMANGGIL controller web yang sama
 * (view()->getData() / JSON) sehingga angka identik dengan web tanpa menyalin query.
 */
abstract class DashPage extends AppPage
{
    /** Role yang diminta middleware `role:Developer|super-admin|superadmin` (backup/update/monitor). */
    public const DEV_ROLES = ['Developer', 'super-admin', 'superadmin'];

    /**
     * Jalankan action controller web dengan request GET baru (query $params) yang juga dipasang
     * sebagai `request()` selama pemanggilan (controller yang memakai helper request()).
     *
     * @return array{view:?string, data:array} view = nama blade (null bila JSON)
     */
    protected function callWeb(string $controller, string $method, array $params = []): array
    {
        $req = Request::create('/' . ltrim((string) $this->request?->path(), '/'), 'GET', array_filter($params, fn ($v) => $v !== null && $v !== ''));
        $user = $this->user;
        $req->setUserResolver(fn () => $user);
        if ($this->request && $this->request->hasSession()) {
            $req->setLaravelSession($this->request->session());
        }

        $prev = app()->bound('request') ? app('request') : null;
        app()->instance('request', $req);
        try {
            $res = app()->call([app($controller), $method], ['request' => $req]);
        } finally {
            if ($prev) app()->instance('request', $prev);
        }

        if ($res instanceof View) return ['view' => $res->name(), 'data' => $res->getData()];
        if ($res instanceof JsonResponse) return ['view' => null, 'data' => (array) $res->getData(true)];

        return ['view' => null, 'data' => []];
    }

    /** Tautan ke modul/halaman native lain — hanya bila modul ada & user boleh melihatnya. */
    protected function link(string $key, ?string $id = null, array $f = []): ?array
    {
        $m = Registry::get($key);
        if (!$m || !$this->user) return null;
        try {
            if (!$m->bind($this->user, $this->request ?? request())->canView($this->user)) return null;
        } catch (\Throwable) {
            return null;
        }
        $out = [$m instanceof AppPage ? 'page' : 'module' => $key];
        if ($id !== null) $out['id'] = $id;
        if ($f) $out['f'] = $f;

        return $out;
    }

    /** Kartu angka (stats item); `link` null dibuang. */
    protected static function stat(string $label, mixed $value, ?string $display = null, ?string $icon = null, ?string $tone = null, ?string $hint = null, ?array $link = null): array
    {
        return array_filter([
            'label'   => $label,
            'value'   => $value,
            'display' => $display ?? self::num($value),
            'icon'    => $icon,
            'tone'    => $tone,
            'hint'    => $hint,
            'link'    => $link,
        ], fn ($v) => $v !== null);
    }

    protected static function isDev(User $user): bool
    {
        try {
            return $user->hasAnyRole(self::DEV_ROLES);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Akses menu + role middleware web (backup/update/monitor hanya Developer/super-admin). */
    protected function devCanView(User $user): bool
    {
        return self::isDev($user) && StaffApiController::canMenu($user, $this->permission());
    }

    /** Blok tombol aksi — hanya aksi global yang tampil/boleh untuk user (null bila kosong). */
    protected function actionsBlock(array $keys): ?array
    {
        $user = $this->user;
        $keys = array_values(array_filter($keys, function ($k) use ($user) {
            $a = $this->action($k);
            if (!$a || !$user || !$a->isVisible(null, $user)) return false;
            if (!$a->routeName() || !\Illuminate\Support\Facades\Route::has($a->routeName())) return false;
            return !$a->needsEdit() || $this->canWrite($user);
        }));

        return $keys ? ['type' => 'actions', 'items' => $keys] : null;
    }

    protected static function bytes(float $b): string
    {
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($b >= 1024 && $i < count($u) - 1) { $b /= 1024; $i++; }
        return number_format($b, $i ? 1 : 0, ',', '.') . ' ' . $u[$i];
    }

    protected static function pct(float $part, float $total, int $dec = 1): string
    {
        return $total > 0 ? number_format($part / $total * 100, $dec, ',', '.') . '%' : '0%';
    }
}
