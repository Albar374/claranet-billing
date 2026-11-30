<?php

namespace App\Support\Features\Approval\Handlers;

use App\Support\Features\Approval\ActionRegistry;
use App\Support\Features\Approval\ApprovalException;
use App\Support\Features\Approval\ApprovalHandler;
use App\Support\Features\Approval\ApprovalRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Dasar handler gerbang persetujuan.
 *
 * describe(): baris payload['details'] (diisi controller saat menahan aksi).
 *
 * replay(): memutar ulang METHOD CONTROLLER ASLI dengan input yang sama persis seperti saat diajukan
 * (payload['replay'] = controller, method, http, route, input, args) — perilaku aksi identik dengan jalur
 * tanpa persetujuan. Gerbang dimatikan selama pemutaran (ActionRegistry::whileReplaying), flash sesi
 * milik aksi tidak bocor ke sesi penyetuju, dan error/flash "error" aksi → ApprovalException.
 * Hanya controller di allowedControllers() yang boleh diputar.
 */
abstract class BaseHandler implements ApprovalHandler
{
    /** @return string[] FQCN controller yang boleh diputar ulang oleh handler ini. */
    protected function allowedControllers(): array
    {
        return [];
    }

    public function describe(ApprovalRequest $r): array
    {
        $rows = [];
        foreach ((array) ($r->payload['details'] ?? []) as $label => $value) {
            $rows[(string) $label] = is_scalar($value) || $value === null
                ? (($value === null || $value === '') ? '-' : (string) $value)
                : json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        return $rows;
    }

    public function execute(ApprovalRequest $r): string
    {
        return $this->replay($r);
    }

    /**
     * Payload replay untuk Approval::request(). $args: daftar argumen method controller, berurutan:
     *   'request'                         → Request hasil susun ulang (input sama),
     *   ['model' => Class, 'id' => .., 'conn' => ?string] → model dimuat ulang saat eksekusi,
     *   skalar lain apa adanya.
     */
    public static function replayPayload(Request $request, string $controller, string $method, array $args = ['request']): array
    {
        return [
            'controller' => $controller,
            'method'     => $method,
            'http'       => strtoupper($request->method()) === 'GET' ? 'POST' : strtoupper($request->method()),
            'route'      => $request->route()?->getName(),
            'input'      => ActionRegistry::input($request),
            'args'       => $args,
        ];
    }

    /** Referensi model untuk argumen replay. */
    public static function modelArg(\Illuminate\Database\Eloquent\Model $m): array
    {
        return ['model' => get_class($m), 'id' => $m->getKey(), 'conn' => $m->getConnectionName()];
    }

    protected function replay(ApprovalRequest $r): string
    {
        $p = $r->payload['replay'] ?? null;
        if (!is_array($p) || empty($p['controller']) || empty($p['method'])) {
            throw new ApprovalException('Data permintaan tidak lengkap (tidak ada aksi untuk dijalankan).');
        }
        $class = (string) $p['controller'];
        if (!in_array($class, $this->allowedControllers(), true) || !class_exists($class) || !method_exists($class, $p['method'])) {
            throw new ApprovalException('Aksi permintaan tidak dikenali.');
        }

        $req = Request::create('/', (string) ($p['http'] ?? 'POST'), (array) ($p['input'] ?? []));
        $req->headers->set('Accept', 'text/html');
        $req->setUserResolver(fn () => auth()->user());
        $routeName = $p['route'] ?? null;
        if ($routeName && ($route = app('router')->getRoutes()->getByName($routeName))) {
            $route = clone $route;
            $route->parameters = [];   // tanpa binding URL; dipakai routeIs() saja
            $req->setRouteResolver(fn () => $route);
        }

        $args = [];
        foreach ((array) ($p['args'] ?? []) as $a) {
            if ($a === 'request') {
                $args[] = $req;
            } elseif (is_array($a) && isset($a['model'])) {
                $mc = (string) $a['model'];
                if (!class_exists($mc)) throw new ApprovalException('Data permintaan rusak.');
                $q = !empty($a['conn']) ? $mc::on($a['conn']) : $mc::query();
                $m = $q->find($a['id'] ?? null);
                if (!$m) throw new ApprovalException('Data ' . class_basename($mc) . ' #' . ($a['id'] ?? '?') . ' sudah tidak ada.');
                $args[] = $m;
            } else {
                $args[] = $a;
            }
        }

        $store = app()->bound('session.store') ? app('session.store') : null;
        $snapshot = $store?->all();
        $flashKeys = ['success', 'error', 'errors', 'warning'];
        $store?->forget($flashKeys);
        if ($store) $req->setLaravelSession($store);

        $prevRequest = app()->bound('request') ? app('request') : null;
        app()->instance('request', $req);

        $flash = [];
        try {
            $controller = app($class);
            $response = ActionRegistry::whileReplaying(fn () => $controller->{$p['method']}(...$args));
            if ($store) foreach ($flashKeys as $k) $flash[$k] = $store->get($k);
        } catch (ValidationException $e) {
            throw new ApprovalException(collect($e->errors())->flatten()->first() ?: 'Data tidak valid.');
        } catch (HttpExceptionInterface $e) {
            throw new ApprovalException($e->getStatusCode() === 404 ? 'Data sudah tidak ada.' : ('Aksi ditolak (' . $e->getStatusCode() . ').'));
        } finally {
            if ($prevRequest) app()->instance('request', $prevRequest);
            if ($store && is_array($snapshot)) {
                $store->flush();
                $store->put($snapshot);
            }
        }

        if ($response instanceof JsonResponse) {
            $d = $response->getData(true);
            if ($response->getStatusCode() >= 400 || (is_array($d) && (($d['success'] ?? true) === false || ($d['ok'] ?? true) === false))) {
                throw new ApprovalException((string) ($d['message'] ?? 'Aksi gagal dijalankan.'));
            }
            return (string) ($d['message'] ?? 'Aksi dijalankan.');
        }

        $errors = $flash['errors'] ?? null;
        if ($errors instanceof ViewErrorBag && $errors->any()) {
            throw new ApprovalException((string) $errors->first());
        }
        if (!empty($flash['error'])) {
            throw new ApprovalException((string) $flash['error']);
        }
        return (string) ($flash['success'] ?? 'Aksi dijalankan.');
    }
}
