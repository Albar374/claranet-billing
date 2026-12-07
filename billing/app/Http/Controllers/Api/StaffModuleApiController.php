<?php

namespace App\Http\Controllers\Api;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\AppModules\Registry;
use App\AppModules\WebProxy;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetCompanyContext;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\DB;

/**
 * Mesin modul native MySkynet (/api/staff/m/*): schema, daftar, detail, form dari definisi
 * App\AppModules\*; semua tulis diteruskan ke route web asli lewat WebProxy.
 * Kontrak JSON: docs/app-native-engine.md.
 */
class StaffModuleApiController extends Controller implements HasMiddleware
{
    private const PER_PAGE = 20;
    private const PER_PAGE_MAX = 100;
    /** Sensor Nominal (User::hidesNominal) — sama dengan teks pengganti web. */
    public const NOMINAL_MASK = 'Rp ••••';
    private const RP_PATTERN = '/(?:Rp\.?|IDR)\s?-?\d{1,3}(?:[.,]\d{3})*(?:[.,]\d+)?/iu';

    /** @var array<string, string[]> "koneksi|tabel" => kolom (cache per proses; skema, bukan data) */
    private static array $columns = [];
    /** Awalan id baris dari DB perusahaan B pada modul gabungan (AppModule::companies). */
    public const COMPANY_B_PREFIX = 'b:';

    /**
     * Selama request modul, guard default = `web` berisi user token yang sama. Relasi Spatie
     * (Role::users(), withCount('users')) memakai guard default untuk mencari model user — guard
     * `sanctum` tidak punya provider sehingga gagal. Guard sanctum tetap utuh & dipulihkan sesudahnya,
     * jadi auth()->user() / $request->user() tetap user token yang sama.
     */
    public static function middleware(): array
    {
        return [static function (Request $request, \Closure $next) {
            // Koneksi DB default & konteks perusahaan dipulihkan sesudah request (baris "b:" / modul
            // gabungan mengganti keduanya) — tidak bocor ke request berikutnya di proses yang sama.
            $ctx = app(CompanyContext::class);
            $prevConn = DB::getDefaultConnection();
            $prevConfig = config('database.default');
            $prevCompany = $ctx->id();
            $restoreDb = function () use ($ctx, $prevConn, $prevConfig, $prevCompany) {
                DB::setDefaultConnection($prevConn);
                config(['database.default' => $prevConfig]);
                $ctx->set($prevCompany);
            };

            $auth = app('auth');
            $prev = $auth->getDefaultDriver();
            $user = $request->user();
            if (!$user || $prev === 'web') {
                try {
                    return $next($request);
                } finally {
                    $restoreDb();
                }
            }

            $auth->guard('web')->setUser($user);
            $auth->shouldUse('web');
            try {
                return $next($request);
            } finally {
                $auth->shouldUse($prev);
                try {
                    $auth->guard($prev)->setUser($user);
                } catch (\Throwable) {
                    // guard tanpa setUser — biarkan
                }
                $restoreDb();
            }
        }];
    }

    // ── Daftar modul & schema ────────────────────────────────────────────────
    public function modules(Request $request)
    {
        $user = $this->boot($request);
        $out = [];
        foreach (Registry::all() as $m) {
            $m->bind($user, $request);
            if (!$m->canView($user)) continue;
            $out[] = [
                'key'         => $m->key(),
                'title'       => $m->title(),
                'icon'        => $m->icon(),
                'menu_routes' => $m->menuRoutes(),
                'page'        => $m instanceof \App\AppModules\AppPage,
                'can'         => array_diff_key($this->can($m, $user), ['view' => 1]),
            ];
        }

        return response()->json(['modules' => $out]);
    }

    public function schema(Request $request, string $module)
    {
        [$m, $user] = $this->resolve($request, $module);
        [$sortField, $sortDir] = $m->defaultSort() + [null, 'desc'];
        $can = $this->can($m, $user);
        $hasForm = $can['create'] || $can['edit'];

        return response()->json([
            'key'    => $m->key(),
            'title'  => $m->title(),
            'icon'   => $m->icon(),
            'list'   => [
                'fields'     => $this->schemas($m->listFields()),
                'filters'    => $this->schemas($m->filters()),
                // Modul dengan handleSearch() sendiri tetap dianggap bisa dicari.
                'searchable' => !empty($m->searchable()) || (new \ReflectionMethod($m, 'handleSearch'))->getDeclaringClass()->getName() !== AppModule::class,
                'sort'       => [
                    'field'   => $sortField,
                    'dir'     => $sortDir,
                    'options' => collect($m->sortable())->map(fn ($l, $k) => ['key' => $k, 'label' => $l])->values(),
                ],
            ],
            'detail'  => ['fields' => $this->schemas(array_filter($m->detailFields(), fn (Field $f) => !$f->isHidden()))],
            'form'    => $hasForm && $m->formFields() ? [
                'fields'        => $this->schemas($m->formFields()),
                'create_fields' => array_map(fn (Field $f) => $f->key(), $m->formFieldsFor('create')),
                'edit_fields'   => array_map(fn (Field $f) => $f->key(), $m->formFieldsFor('edit')),
            ] : null,
            'actions' => array_values(array_map(fn (Action $a) => $a->toSchema(), array_filter($m->actions(), fn (Action $a) => $this->actionAllowed($m, $user, $a, null, false)))),
            'can'     => $can,
        ] + (($tabs = $this->tabs($m, $user, $request)) ? ['tabs' => $tabs] : []));
    }

    /**
     * Halaman native (AppPage): blok dashboard/grafik/peta/konsol. Filter f[...] sama dengan daftar modul;
     * aksi = aksi global modul (POST /{key}/_/action/{aksi}). Lihat docs "Halaman native".
     */
    public function page(Request $request, string $module)
    {
        [$m, $user] = $this->resolve($request, $module);
        abort_unless($m instanceof \App\AppModules\AppPage, 404, 'Halaman tidak ditemukan.');
        $f = (array) $request->query('f', []);

        return response()->json([
            'key'     => $m->key(),
            'title'   => $m->title(),
            'icon'    => $m->icon(),
            'page'    => true,
            'refresh' => $m->refresh(),
            'filters' => array_values(array_map(function (Field $field) use ($f) {
                $s = $field->toSchema();
                $s['value'] = $f[$field->key()] ?? $field->getDefault();
                return $s;
            }, $m->filters())),
            'actions' => array_values(array_map(fn (Action $a) => $a->toSchema(), array_filter($m->actions(),
                fn (Action $a) => $a->isGlobal() && $this->actionAllowed($m, $user, $a, null, false) && $a->isVisible(null, $user)))),
            'can'     => ['edit' => $m->canWrite($user)],
            'blocks'  => array_values(array_filter($m->blocks($user, $request))),
        ]);
    }

    // ── Baca ─────────────────────────────────────────────────────────────────
    public function index(Request $request, string $module)
    {
        [$m, $user] = $this->resolve($request, $module);
        $perPage = (int) $request->query('per_page', self::PER_PAGE);
        $perPage = $perPage < 1 ? self::PER_PAGE : min($perPage, self::PER_PAGE_MAX);
        $pageNo = max(1, (int) $request->query('page', 1));
        $mask = $this->masksNominal($user);

        $conns = $this->mergeConnections($m, $user);
        if ($conns) {
            [$page, $summary] = $this->mergedPage($m, $user, $request, $conns, $perPage, $pageNo);
        } else {
            [$q] = $this->listQuery($m, $user, $request);
            $summary = $this->summary($m, $user, $q);
            $page = $q->paginate($perPage, ['*'], 'page', $pageNo);
        }

        return response()->json([
            'data' => $page->getCollection()->map(fn (Model $row) => $mask ? $this->maskRow($this->row($m, $row)) : $this->row($m, $row))->values(),
            'meta' => [
                'page'      => $page->currentPage(),
                'per_page'  => $page->perPage(),
                'total'     => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ] + ($summary ? ['summary' => $summary] : []));
    }

    /**
     * Query daftar: query() modul + cari + filter + urut.
     * @return array{0: Builder, 1: ?string, 2: string} [query, kolom urut (tanpa qualify), arah]
     */
    private function listQuery(AppModule $m, User $user, Request $request): array
    {
        $q = \App\Support\Features\Branch\BranchStaff::scopeModule($m, $m->query($user, $request), $user); // MULTI CABANG (no-op bila mati)

        $term = trim((string) $request->query('q', ''));
        if ($term !== '' && !$m->handleSearch($q, $term) && ($cols = $m->searchable())) {
            $q->where(function (Builder $w) use ($cols, $term) {
                $like = '%' . addcslashes($term, '%_\\') . '%';
                foreach ($cols as $col) {
                    if (str_contains($col, '.')) {
                        $rel = substr($col, 0, strrpos($col, '.'));
                        $c = substr($col, strrpos($col, '.') + 1);
                        $w->orWhereHas($rel, fn ($r) => $r->where($c, 'like', $like));
                    } else {
                        $w->orWhere($w->qualifyColumn($col), 'like', $like);
                    }
                }
            });
        }

        $f = $request->query('f', []);
        foreach ($m->filters() as $filter) {
            $v = is_array($f) ? ($f[$filter->key()] ?? null) : null;
            if ($v === null || $v === '' || $v === []) continue;
            $this->applyFilter($q, $filter, $v);
        }

        [$sortField, $sortDir] = $m->defaultSort() + [null, 'desc'];
        $sort = (string) $request->query('sort', '');
        if ($sort !== '' && array_key_exists($sort, $m->sortable())) {
            $sortField = $sort;
            $sortDir = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        } elseif ($request->filled('dir') && $sortField) {
            $sortDir = strtolower((string) $request->query('dir')) === 'desc' ? 'desc' : 'asc';
        }
        $sortDir = $sortDir === 'asc' ? 'asc' : 'desc';
        if ($sortField) {
            $col = $this->sortColumn($q, $sortField);
            $q->reorder()->orderBy($col, $sortDir);
            $q->orderBy($q->getModel()->getQualifiedKeyName(), $sortDir);
        }

        return [$q, $sortField ?: null, $sortDir];
    }

    // ── Gabung DB perusahaan (AppModule::companies) ─────────────────────────
    /** Koneksi yang digabung (>= 2, terdaftar) — [] = mode satu koneksi. */
    private function mergeConnections(AppModule $m, User $user): array
    {
        // Diputuskan sekali per request (sebelum konteks B dimasuki baris "b:") — atribut request,
        // bukan properti controller (instance controller dipakai ulang antar request).
        $attrs = request()->attributes;
        $cacheKey = '_app_module_merge.' . $m->key();
        if (is_array($cached = $attrs->get($cacheKey))) return $cached;
        $known = array_keys((array) config('database.connections', []));
        $conns = array_values(array_unique(array_filter((array) $m->companies($user), fn ($c) => is_string($c) && in_array($c, $known, true))));
        $conns = count($conns) >= 2 ? $conns : [];
        $attrs->set($cacheKey, $conns);
        return $conns;
    }

    /** Jalankan $fn dengan koneksi DB default = $conn (konteks perusahaan tidak diubah), lalu pulihkan. */
    private function onConnection(string $conn, \Closure $fn): mixed
    {
        $prevConn = DB::getDefaultConnection();
        $prevConfig = config('database.default');
        DB::setDefaultConnection($conn);
        config(['database.default' => $conn]);
        try {
            return $fn();
        } finally {
            DB::setDefaultConnection($prevConn);
            config(['database.default' => $prevConfig]);
        }
    }

    /**
     * Daftar gabungan: query() + cari/filter per koneksi, gabung, urut di memori (kolom sort aktif lalu
     * key), paginate. Ringkasan: listSummary() per koneksi; nilai angka dijumlah per posisi item.
     * @return array{0: LengthAwarePaginator, 1: array}
     */
    private function mergedPage(AppModule $m, User $user, Request $request, array $conns, int $perPage, int $pageNo): array
    {
        $rows = collect();
        $summaries = [];
        $sortField = null;
        $sortDir = 'desc';
        foreach ($conns as $conn) {
            [$part, $sum, $sortField, $sortDir] = $this->onConnection($conn, function () use ($m, $user, $request) {
                [$q, $field, $dir] = $this->listQuery($m, $user, $request);
                return [$q->get(), $m->listSummary(clone $q, $user), $field, $dir];
            });
            $rows = $rows->concat($part->all());
            if ($sum) $summaries[] = $sum;
        }

        if ($sortField) {
            $attr = str_contains($sortField, '.') ? substr($sortField, strrpos($sortField, '.') + 1) : $sortField;
            $sorted = $rows->all();
            usort($sorted, function (Model $a, Model $b) use ($attr, $sortDir) {
                $c = self::compareValues($a->getAttribute($attr), $b->getAttribute($attr));
                if ($c === 0) $c = self::compareValues($a->getKey(), $b->getKey());
                return $sortDir === 'asc' ? $c : -$c;
            });
            $rows = collect($sorted);
        }

        $page = new LengthAwarePaginator($rows->forPage($pageNo, $perPage)->values(), $rows->count(), $perPage, $pageNo);

        return [$page, $this->summaryItems($this->mergeSummaries($summaries), $user)];
    }

    /** Pembanding nilai urut (null terkecil; tanggal → timestamp; angka numerik; teks tanpa beda huruf). */
    private static function compareValues(mixed $a, mixed $b): int
    {
        $norm = function ($v) {
            if ($v instanceof \BackedEnum) $v = $v->value;
            if ($v instanceof \DateTimeInterface) return $v->getTimestamp();
            return $v;
        };
        $a = $norm($a);
        $b = $norm($b);
        if ($a === null || $b === null) return $a === $b ? 0 : ($a === null ? -1 : 1);
        if (is_numeric($a) && is_numeric($b)) return $a + 0 <=> $b + 0;
        if (is_scalar($a) && is_scalar($b)) {
            $sa = (string) $a;
            $sb = (string) $b;
            // Tanggal teks ("2026-11-14 10:00:00") urut leksikal sudah benar.
            return strcmp(mb_strtolower($sa), mb_strtolower($sb));
        }
        return 0;
    }

    /** Gabung ringkasan per koneksi: item per posisi; value angka dijumlah (display dihitung ulang). */
    private function mergeSummaries(array $summaries): array
    {
        if (!$summaries) return [];
        $out = array_values(array_shift($summaries));
        foreach ($summaries as $more) {
            foreach (array_values($more) as $i => $it) {
                if (!isset($out[$i])) { $out[$i] = $it; continue; }
                $a = is_array($out[$i]) ? $out[$i] : ['value' => $out[$i]];
                $b = is_array($it) ? $it : ['value' => $it];
                if (is_numeric($a['value'] ?? null) && is_numeric($b['value'] ?? null)) {
                    $a['value'] = $a['value'] + $b['value'];
                    unset($a['display']);
                }
                $out[$i] = $a;
            }
        }
        return $out;
    }

    /**
     * Id API → [id model, koneksi]. "b:<id>" pada modul gabungan → konteks perusahaan B untuk sisa
     * request (sama dengan ?c=b web: DB default mysql_b, CompanyContext B) agar detail, form,
     * dan tulis lewat WebProxy (c=b) mengenai DB yang benar.
     */
    private function enterRowCompany(AppModule $m, User $user, string $id): string
    {
        if (!str_starts_with($id, self::COMPANY_B_PREFIX)) return $id;
        $conns = $this->mergeConnections($m, $user);
        if (!in_array(CompanyContext::CONNECTION_B, $conns, true)) return $id;

        app(CompanyContext::class)->set(CompanyContext::COMPANY_B);
        DB::setDefaultConnection(CompanyContext::CONNECTION_B);
        config(['database.default' => CompanyContext::CONNECTION_B]);

        return substr($id, strlen(self::COMPANY_B_PREFIX));
    }

    public function show(Request $request, string $module, string $id)
    {
        [$m, $user] = $this->resolve($request, $module);
        $model = $this->find($m, $user, $request, $id);
        $row = $this->row($m, $model);
        $detail = $m->detail($model);
        $can = $this->can($m, $user);
        $allowed = array_filter($m->actions(), fn (Action $a) => !$a->isGlobal() && $this->actionAllowed($m, $user, $a, $model));
        if ($this->masksNominal($user)) {
            $row = $this->maskRow($row);
            $detail['fields'] = $this->maskFields($detail['fields'] ?? []);
            if (isset($detail['sections']) && is_array($detail['sections'])) {
                foreach ($detail['sections'] as $i => $sec) {
                    if (is_array($sec) && isset($sec['fields']) && is_array($sec['fields'])) {
                        $detail['sections'][$i]['fields'] = $this->maskFields($sec['fields']);
                    }
                }
            }
        }

        return response()->json(array_merge([
            'id'       => $row['id'],
            'title'    => $row['title'] ?? null,
            'subtitle' => $row['subtitle'] ?? null,
            'badge'    => $row['badge'] ?? null,
            'fields'   => $detail['fields'] ?? [],
        ], isset($detail['sections']) ? ['sections' => $detail['sections']] : [], [
            'actions'      => array_values(array_map(fn (Action $a) => $a->key(), $allowed)),
            'action_items' => array_values(array_map(fn (Action $a) => $a->toSchema($model), $allowed)),
            'can' => [
                'edit'   => $can['edit'] && $m->allows('edit', $model),
                'delete' => $can['delete'] && $m->allows('delete', $model),
            ],
        ]));
    }

    /** Form tambah (id null) / edit: field + nilai awal. */
    public function form(Request $request, string $module, ?string $id = null)
    {
        [$m, $user] = $this->resolve($request, $module);
        $can = $this->can($m, $user);
        $mode = $id === null ? 'create' : 'edit';
        if (!$can[$mode]) {
            return $this->deny($m->route($mode === 'create' ? 'store' : 'update') ? 'Anda hanya memiliki akses lihat pada menu ini.' : 'Aksi tidak didukung.');
        }

        $values = [];
        if ($mode === 'edit') {
            $model = $this->find($m, $user, $request, $id);
            if (!$m->allows('edit', $model)) return $this->deny('Data ini tidak dapat diubah.');
            $values = $m->formValues($model);
        }

        $fields = [];
        foreach ($m->formFieldsFor($mode) as $f) {
            $fields[] = $f->toSchema() + ['value' => $mode === 'edit' ? ($values[$f->key()] ?? null) : $f->getDefault()];
        }

        return response()->json(['mode' => $mode, 'fields' => $fields]);
    }

    public function options(Request $request, string $module, string $field)
    {
        [$m, $user] = $this->resolve($request, $module);
        $q = trim((string) $request->query('q', ''));

        $all = array_merge($m->formFields(), $m->filters());
        foreach ($m->actions() as $a) $all = array_merge($all, $a->getFields());
        $def = collect($all)->first(fn (Field $f) => $f->key() === $field);
        if (!$def) {
            return response()->json(['message' => 'Field tidak ditemukan.'], 404);
        }

        $data = $def->isRemote() ? $m->options($field, $q) : ($def->getOptions() ?? $m->options($field, $q));
        if (!$def->isRemote() && $q !== '') {
            $data = array_values(array_filter($data, fn ($o) => mb_stripos((string) $o['label'], $q) !== false));
        }

        return response()->json(['data' => array_values(array_slice($data, 0, 100))]);
    }

    // ── Tulis (diteruskan ke web) ────────────────────────────────────────────
    public function store(Request $request, string $module)
    {
        [$m, $user] = $this->resolve($request, $module);
        if (!$this->can($m, $user)['create']) return $this->deny($this->writeDenyMessage($m, 'store'));

        $data = $this->payload($request);
        $res = WebProxy::call($user, $m->route('store'), $m->storeParams($data), $m->toWebInput($data, 'create'), $this->files($m, $request, 'create'), 'POST', $m->acceptJson());

        return $this->respond($m, $res, 'create', true);
    }

    public function update(Request $request, string $module, string $id)
    {
        [$m, $user] = $this->resolve($request, $module);
        if (!$this->can($m, $user)['edit']) return $this->deny($this->writeDenyMessage($m, 'update'));
        $model = $this->find($m, $user, $request, $id);
        if (!$m->allows('edit', $model)) return $this->deny('Data ini tidak dapat diubah.');

        $data = $this->payload($request);
        $res = WebProxy::call($user, $m->route('update'), $m->routeParams($model), $m->toWebInput($data, 'edit', $model), $this->files($m, $request, 'edit'), $this->method($m->updateMethod(), ['PUT', 'PATCH', 'POST'], 'PUT'), $m->acceptJson());
        $res['id'] ??= $this->apiId($m, $model);

        return $this->respond($m, $res, 'edit');
    }

    public function destroy(Request $request, string $module, string $id)
    {
        [$m, $user] = $this->resolve($request, $module);
        if (!$this->can($m, $user)['delete']) return $this->deny($this->writeDenyMessage($m, 'destroy'));
        $model = $this->find($m, $user, $request, $id);
        if (!$m->allows('delete', $model)) return $this->deny('Data ini tidak dapat dihapus.');

        $res = WebProxy::call($user, $m->route('destroy'), $m->routeParams($model), $m->extraInput('delete', $model, []), [], $this->method($m->destroyMethod(), ['DELETE', 'POST'], 'DELETE'), $m->acceptJson());

        return $this->respond($m, $res, 'delete');
    }

    public function action(Request $request, string $module, string $id, string $action)
    {
        [$m, $user] = $this->resolve($request, $module);
        $a = $m->action($action);
        if (!$a || !$a->routeName() || !\Illuminate\Support\Facades\Route::has($a->routeName())) {
            return response()->json(['message' => 'Aksi tidak ditemukan.'], 404);
        }
        $model = null;
        if (!$a->isGlobal()) {
            if ($id === '_') return response()->json(['message' => 'Aksi ini membutuhkan data.'], 404);
            $model = $this->find($m, $user, $request, $id);
        }
        if (!$this->actionAllowed($m, $user, $a, $model)) {
            return $this->deny($a->needsEdit() && !$m->canWrite($user) ? 'Anda hanya memiliki akses lihat pada menu ini.' : 'Aksi tidak diizinkan.');
        }

        $data = $this->payload($request);
        $files = $this->collectFiles($a->getFields(), $request);
        $res = WebProxy::call($user, $a->routeName(), $a->routeParams($model), $a->buildInput($model, $data), $files, $a->getMethod(), $m->acceptJson());
        if ($model) $res['id'] ??= $this->apiId($m, $model);

        return $this->respond($m, $res, 'action', false, $a->getFields());
    }

    /**
     * Unduh berkas (Action::download): GET /{module}/{id|_}/download/{aksi}?<isian aksi>.
     * Aturan sama dengan action() (izin, aksi global `_`, baris "b:" → konteks perusahaan B); route web
     * dijalankan lewat WebProxy::raw → body + Content-Type + Content-Disposition diteruskan apa adanya.
     * Redirect/HTML login → 403 JSON; error lain → JSON {message}.
     */
    public function download(Request $request, string $module, string $id, string $action)
    {
        [$m, $user] = $this->resolve($request, $module);
        $a = $m->action($action);
        if (!$a || !$a->isDownload() || !$a->routeName() || !\Illuminate\Support\Facades\Route::has($a->routeName())) {
            return response()->json(['message' => 'Unduhan tidak ditemukan.'], 404);
        }
        $model = null;
        if (!$a->isGlobal()) {
            if ($id === '_') return response()->json(['message' => 'Aksi ini membutuhkan data.'], 404);
            $model = $this->find($m, $user, $request, $id);
        }
        if (!$this->actionAllowed($m, $user, $a, $model)) {
            return $this->deny($a->needsEdit() && !$m->canWrite($user) ? 'Anda hanya memiliki akses lihat pada menu ini.' : 'Aksi tidak diizinkan.');
        }

        $data = $this->payload($request);
        $out = WebProxy::raw($user, $a->routeName(), $a->routeParams($model), $a->buildInput($model, $data), $a->getMethod());
        if (!$out['file']) {
            return $this->respond($m, $out['result'], 'action', false, $a->getFields());
        }

        $file = $out['file'];
        $disp = (string) $file->headers->get('Content-Disposition');
        if (!preg_match('/filename/i', $disp)) {
            $ext = match (true) {
                str_contains((string) $file->headers->get('Content-Type'), 'pdf') => 'pdf',
                str_contains((string) $file->headers->get('Content-Type'), 'spreadsheet') => 'xlsx',
                str_contains((string) $file->headers->get('Content-Type'), 'csv') => 'csv',
                str_contains((string) $file->headers->get('Content-Type'), 'zip') => 'zip',
                str_contains((string) $file->headers->get('Content-Type'), 'sql') => 'sql',
                default => 'bin',
            };
            $name = \Illuminate\Support\Str::slug($m->key() . '-' . $a->key()) . '-' . now()->format('Ymd-His') . '.' . $ext;
            $file->headers->set('Content-Disposition', 'attachment; filename="' . $name . '"');
        }
        $file->headers->set('Cache-Control', 'no-store, private');
        $file->headers->set('X-Content-Type-Options', 'nosniff');

        return $file;
    }

    // ── Internal ─────────────────────────────────────────────────────────────
    /** Konteks perusahaan sama dengan web (SetCompanyContext) untuk user API. */
    private function boot(Request $request): User
    {
        $user = $request->user();
        app(SetCompanyContext::class)->handle($request, fn () => response('', 204));

        return $user;
    }

    /** @return array{0: AppModule, 1: User} */
    private function resolve(Request $request, string $key): array
    {
        $user = $this->boot($request);
        $m = Registry::get($key);
        abort_if(!$m, 404, 'Modul tidak ditemukan.');
        $m->bind($user, $request);
        abort_unless($m->canView($user), 403, 'Anda tidak memiliki akses ke menu ini.');

        return [$m, $user];
    }

    private function find(AppModule $m, User $user, Request $request, string $id): Model
    {
        $id = $this->enterRowCompany($m, $user, $id);
        $q = \App\Support\Features\Branch\BranchStaff::scopeModule($m, $m->query($user, $request), $user); // MULTI CABANG (no-op bila mati)
        $model = $q->whereKey($id)->first();
        abort_if(!$model, 404, 'Data tidak ditemukan.');

        return $model;
    }

    /** @return array{view:bool, create:bool, edit:bool, delete:bool} */
    private function can(AppModule $m, User $user): array
    {
        $write = $m->canWrite($user);

        return [
            'view'   => true,
            'create' => $write && (bool) $m->route('store') && (bool) $m->formFieldsFor('create'),
            'edit'   => $write && (bool) $m->route('update') && (bool) $m->formFieldsFor('edit'),
            'delete' => $write && (bool) $m->route('destroy'),
        ];
    }

    private function actionAllowed(AppModule $m, User $user, Action $a, ?Model $model, bool $checkRow = true): bool
    {
        if (!$a->routeName() || !\Illuminate\Support\Facades\Route::has($a->routeName())) return false;
        if ($a->needsEdit() && !$m->canWrite($user)) return false;
        if (!$checkRow) return true;

        return $a->isVisible($model, $user) && (!$model || $m->allows($a->key(), $model));
    }

    private function method(string $method, array $allowed, string $default): string
    {
        $method = strtoupper(trim($method));
        return in_array($method, $allowed, true) ? $method : $default;
    }

    /**
     * Kolom ORDER BY: kolom tabel model di-qualify (hindari ambigu saat join); alias/agregat
     * (withCount, addSelect, selectRaw ... as x) atau kolom bertitik dipakai apa adanya.
     */
    private function sortColumn(Builder $q, string $field): string
    {
        if (str_contains($field, '.')) return $field;
        $model = $q->getModel();
        $cacheKey = $model->getConnectionName() . '|' . $model->getTable();
        if (!array_key_exists($cacheKey, self::$columns)) {
            try {
                self::$columns[$cacheKey] = $model->getConnection()->getSchemaBuilder()->getColumnListing($model->getTable());
            } catch (\Throwable) {
                self::$columns[$cacheKey] = [];
            }
        }
        $cols = self::$columns[$cacheKey];
        if ($cols) {
            return in_array($field, $cols, true) ? $q->qualifyColumn($field) : $field;
        }

        // Daftar kolom tidak tersedia (model virtual) → aturan lama.
        return str_ends_with($field, '_count') ? $field : $q->qualifyColumn($field);
    }

    /** Tab modul bersaudara yang boleh dilihat user (>= 2) — null bila tidak ada. */
    private function tabs(AppModule $m, User $user, Request $request): ?array
    {
        $out = [];
        foreach (Registry::siblings($m->key()) as $t) {
            $sib = $t['key'] === $m->key() ? $m : Registry::get($t['key']);
            try {
                if ($sib && ($sib === $m || $sib->bind($user, $request)->canView($user))) $out[] = $t;
            } catch (\Throwable) {
                // modul bermasalah — lewati
            }
        }
        return count($out) >= 2 ? $out : null;
    }

    /** listSummary() → [{label, value, display, tone?}] (disensor bila Sensor Nominal aktif). */
    private function summary(AppModule $m, User $user, Builder $q): array
    {
        return $this->summaryItems($m->listSummary(clone $q, $user), $user);
    }

    private function summaryItems(array $items, User $user): array
    {
        if (!$items) return [];
        $mask = $this->masksNominal($user);
        $out = [];
        foreach ($items as $k => $it) {
            if (!is_array($it)) $it = ['label' => is_string($k) ? $k : '', 'value' => $it];
            $value = $it['value'] ?? null;
            $type = $it['type'] ?? (isset($it['money']) && $it['money'] ? 'money' : null);
            $display = isset($it['display']) ? (string) $it['display'] : match (true) {
                $value === null || $value === '' => '-',
                $type === 'money' => Field::formatMoney($value),
                is_int($value) || is_float($value) || $type === 'number' => is_numeric($value) ? Field::formatNumber($value) : (string) $value,
                default => is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE),
            };
            $entry = ['label' => (string) ($it['label'] ?? ''), 'value' => $value, 'display' => $display];
            if (isset($it['tone'])) $entry['tone'] = (string) $it['tone'];
            if ($mask) {
                if ($type === 'money') {
                    $entry['value'] = null;
                    $entry['display'] = self::NOMINAL_MASK;
                } elseif (($masked = self::maskText($display)) !== $display) {
                    $entry['value'] = null;
                    $entry['display'] = $masked;
                }
            }
            $out[] = $entry;
        }
        return $out;
    }

    private function masksNominal(User $user): bool
    {
        try {
            return method_exists($user, 'hidesNominal') && $user->hidesNominal();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Teks "Rp 150.000" → "Rp ••••" (sama dengan sensor DOM web). */
    public static function maskText(?string $text): ?string
    {
        return $text === null ? null : preg_replace(self::RP_PATTERN, self::NOMINAL_MASK, $text);
    }

    private function maskRow(array $row): array
    {
        foreach (['title', 'subtitle', 'meta'] as $k) {
            if (isset($row[$k]) && is_string($row[$k])) $row[$k] = self::maskText($row[$k]);
        }
        if (isset($row['badge']['label']) && is_string($row['badge']['label'])) $row['badge']['label'] = self::maskText($row['badge']['label']);
        return $row;
    }

    /** Field detail/section: tipe money → value null + "Rp ••••"; teks ber-Rp lain disensor. */
    private function maskFields(array $fields): array
    {
        foreach ($fields as $i => $f) {
            if (!is_array($f)) continue;
            if (($f['type'] ?? null) === 'money') {
                $fields[$i]['value'] = null;
                $fields[$i]['display'] = self::NOMINAL_MASK;
                continue;
            }
            $display = isset($f['display']) && is_string($f['display']) ? $f['display'] : null;
            if ($display !== null && ($masked = self::maskText($display)) !== $display) {
                $fields[$i]['display'] = $masked;
                $fields[$i]['value'] = null;
            }
        }
        return $fields;
    }

    private function row(AppModule $m, Model $model): array
    {
        $row = $m->row($model);
        $row['id'] = $row['id'] ?? $model->getKey();
        if ($this->isCompanyBRow($m, $model)) {
            $row['id'] = self::COMPANY_B_PREFIX . $row['id'];
        }

        return $row;
    }

    /** Baris dari DB perusahaan B pada modul gabungan (id diberi awalan "b:"). */
    private function isCompanyBRow(AppModule $m, Model $model): bool
    {
        return $model->getConnectionName() === CompanyContext::CONNECTION_B && $this->user()
            && in_array(CompanyContext::CONNECTION_B, $this->mergeConnections($m, $this->user()), true);
    }

    private function user(): ?User
    {
        $u = request()->user();
        return $u instanceof User ? $u : null;
    }

    private function schemas(array $fields): array
    {
        return array_values(array_map(fn (Field $f) => $f->toSchema(), $fields));
    }

    private function applyFilter(Builder $q, Field $f, mixed $v): void
    {
        if ($fn = $f->applier()) {
            $fn($q, $v);
            return;
        }
        $col = $q->qualifyColumn($f->key());
        match ($f->getType()) {
            'toggle'      => $q->where($col, filter_var($v, FILTER_VALIDATE_BOOLEAN)),
            'date'        => $q->whereDate($col, $v),
            'multiselect' => $q->whereIn($col, (array) $v),
            default       => is_array($v) ? $q->whereIn($col, $v) : $q->where($col, $v),
        };
    }

    /** Body aplikasi: field di root JSON/multipart (atau di dalam `data`). */
    private function payload(Request $request): array
    {
        $data = $request->input('data');
        $data = is_array($data) ? $data : $request->except(['_method', '_token']);

        return array_filter($data, fn ($v) => !$v instanceof UploadedFile
            && !(is_array($v) && $v !== [] && collect(\Illuminate\Support\Arr::flatten($v))->every(fn ($x) => $x instanceof UploadedFile)));
    }

    private function files(AppModule $m, Request $request, string $mode): array
    {
        return $this->collectFiles($m->formFieldsFor($mode), $request);
    }

    /**
     * File dari aplikasi → [input web => UploadedFile | UploadedFile[]]. Field `multiple` menerima
     * `key[]` / `key[i]` (satu file pun dijadikan daftar) → web menerima `input[]`.
     */
    private function collectFiles(array $fields, Request $request): array
    {
        $out = [];
        foreach ($fields as $f) {
            if (!$f->isFileType()) continue;
            $file = $request->file($f->key());
            if ($f->isMultipleFile()) {
                $list = array_values(array_filter(is_array($file) ? \Illuminate\Support\Arr::flatten($file) : [$file], fn ($x) => $x instanceof UploadedFile));
                if ($list) $out[$f->inputName()] = $list;
            } elseif ($file instanceof UploadedFile) {
                $out[$f->inputName()] = $file;
            } elseif (is_array($file) && ($first = collect(\Illuminate\Support\Arr::flatten($file))->first(fn ($x) => $x instanceof UploadedFile))) {
                $out[$f->inputName()] = $first;
            }
        }
        return $out;
    }

    /** Id baris seperti di daftar ("b:" untuk DB B pada modul gabungan). */
    private function apiId(AppModule $m, Model $model): string
    {
        return ($this->isCompanyBRow($m, $model) ? self::COMPANY_B_PREFIX : '') . $model->getKey();
    }

    private function writeDenyMessage(AppModule $m, string $kind): string
    {
        return $m->route($kind) ? 'Anda hanya memiliki akses lihat pada menu ini.' : 'Aksi tidak didukung.';
    }

    private function deny(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 403);
    }

    /** Hasil WebProxy → JSON aplikasi (error input web dipetakan balik ke key field). */
    private function respond(AppModule $m, array $res, string $mode, bool $created = false, array $extraFields = []): JsonResponse
    {
        if ($res['ok']) {
            $id = $res['id'] ?? null;
            if ($id === null) {
                $d = $res['data'] ?? [];
                $id = $d['id'] ?? ($d['data']['id'] ?? null);
            }
            if ($id === null && $created) {
                $id = WebProxy::idFromRedirect($res['redirect'], [$m->routes()['show'] ?? null, $m->routes()['edit'] ?? null]);
            }

            return response()->json(array_filter([
                'message' => $res['message'],
                'id'      => $id !== null ? (string) $id : null,
            ], fn ($v) => $v !== null), $created ? 201 : 200);
        }

        // 502/503/504 dari web = perangkat/layanan luar tak terjangkau (pesan web diteruskan) → 422, bukan 500.
        $status = in_array($res['status'], [401, 403, 404, 409, 419, 422, 423, 429], true) ? $res['status']
            : ($res['status'] >= 500 && !in_array($res['status'], [502, 503, 504], true) ? 500 : 422);
        $body = ['message' => $res['message'] ?? 'Permintaan gagal.'];
        if ($status === 422) {
            $fields = array_merge($mode === 'action' ? [] : $m->formFieldsFor($mode === 'delete' ? 'edit' : $mode), $extraFields);
            $body['errors'] = (object) $this->mapErrors($res['errors'] ?? [], $fields);
        }

        return response()->json($body, $status);
    }

    private function mapErrors(array $errors, array $fields): array
    {
        $map = [];
        $subs = [];
        foreach ($fields as $f) {
            if ($f->inputName() !== $f->key()) $map[$f->inputName()] = $f->key();
            if ($f->getType() === 'repeater') {
                foreach ($f->getFields() as $sf) {
                    if ($sf->inputName() !== $sf->key()) $subs[$f->inputName()][$sf->inputName()] = $sf->key();
                }
            }
        }
        $out = [];
        foreach ($errors as $name => $msgs) {
            // items.0.desc_input → items.0.desc (sub-field repeater dengan input berbeda)
            if (preg_match('/^(.+?)\.(\d+)\.(.+)$/', (string) $name, $mm) && isset($subs[$mm[1]][$mm[3]])) {
                $name = $mm[1] . '.' . $mm[2] . '.' . $subs[$mm[1]][$mm[3]];
            }
            $key = $name;
            foreach ($map as $input => $fieldKey) {
                if ($name === $input || str_starts_with($name, $input . '.')) {
                    $key = $fieldKey . substr($name, strlen($input));
                    break;
                }
            }
            $out[$key] = array_values(array_merge($out[$key] ?? [], (array) $msgs));
        }

        return $out;
    }
}
