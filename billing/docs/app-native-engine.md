# Mesin Native MySkynet (App Module Engine)

Semua menu billing web tampil **native** di aplikasi MySkynet tanpa menulis layar Android per menu.
Server mendeskripsikan setiap modul (daftar, detail, form, aksi) sebagai JSON; aplikasi merendernya
dengan komponen native (desain sama dengan layar MySkynet yang ada). Menu yang belum punya modul tetap
dibuka lewat WebView (`/app/sso`), jadi tidak ada fitur yang hilang selama migrasi.

**Sinkron dengan web**
- Baca data: query modul memakai model & scope yang sama dengan controller web (filter company/reseller,
  `CheckMenuAccess`, dsb.).
- Tulis data (create/update/delete/aksi): **diteruskan ke route web aslinya** (`WebProxy`) dengan user yang
  sama, header `Accept: application/json` → validasi, service, log, notifikasi WA, sinkron Mikrotik, dll.
  identik dengan web. Modul hanya memetakan field → nama input form web.
- Hak akses: permission menu web (`<route>`) untuk lihat, `<route>.edit` (`User::canEditMenu`) untuk tulis.
  Ubah role di web → aplikasi ikut berubah.

## Backend (`billing/`)

```
app/AppModules/AppModule.php          base class (abstract)
app/AppModules/Field.php              builder field (list/detail/form)
app/AppModules/Action.php             builder aksi
app/AppModules/WebProxy.php           teruskan tulis ke route web (sub-request internal)
app/AppModules/Registry.php           gabungkan semua registry grup
app/AppModules/<Grup>/Registry.php    daftar modul grup (satu file per grup → agen paralel tak bentrok)
app/AppModules/<Grup>/*Module.php     definisi modul
app/Http/Controllers/Api/StaffModuleApiController.php
```

`AppModule` (properti/metode yang diisi modul):
| anggota | arti |
|---|---|
| `key()` | kunci unik, mis. `customers` (dipakai di URL) |
| `title()` / `icon()` | judul & ikon FA (default ambil dari item menu) |
| `menuRoutes()` | nama route menu web yang digantikan modul ini, mis. `['customers.index']`. Item `WebMenu` dengan route ini mendapat `native: {module}`. Varian ber-`from`: `'prospects.index@kemitraan'` (lihat "Hook tambahan") |
| `permission()` | permission lihat (default `menuRoutes()[0]`) |
| `query(User $u, Request $r)` | Builder Eloquent daftar — **salin scope dari controller index web** |
| `listFields()` / `detailFields()` / `formFields()` | array `Field` |
| `filters()` | array `Field` (select/date/toggle) untuk chip filter |
| `searchable()` | kolom pencarian `q` |
| `defaultSort()` | `['created_at','desc']` |
| `row($model)` | `{id, title, subtitle, badge?:{label,tone}, meta?:string, avatar?:url}` untuk baris daftar |
| `detail($model)` | nilai field detail (default dari `detailFields`) + `sections` opsional |
| `routes()` | route web untuk tulis: `['store'=>'customers.store','update'=>'customers.update','destroy'=>'customers.destroy']` (null = tidak didukung) |
| `actions()` | aksi baris/detail (`Action`) → route web + konfirmasi + input tambahan |
| `options(string $field, string $q)` | opsi remote untuk select besar |

`Field` (fluent): `Field::make('name','Nama')->type('text')->required()->rules(...)->input('name')->options([...])->remote()->help('...')->readonly()->money()->badge()->hidden()->min()->max()->placeholder()->default()->showIf('type','=','pppoe')`.

Tipe field: `text, textarea, number, money, email, phone, password, date, datetime, time, select, multiselect, toggle, file, image, location, color, url, json, readonly, repeater` (lihat "Hook tambahan"; file/image `->multiple()` di "Hook tambahan (2)").

### Endpoint (`auth:sanctum`, `staff.user`, prefix `/api/staff/m`)
| Method | Path | Balasan |
|---|---|---|
| GET | `/` | `{modules:[{key,title,icon,menu_routes,can:{create,edit,delete}}]}` |
| GET | `/{module}/schema` | `{key,title,icon,list:{fields,filters,searchable,sort},detail:{fields},form:{fields}|null,actions,can:{view,create,edit,delete}}` |
| GET | `/{module}?q=&page=&per_page=&sort=&dir=&f[<filter>]=` | `{data:[row], meta:{page,per_page,total,last_page}}` |
| GET | `/{module}/{id}` | `{id,title,subtitle,badge,fields:[{key,label,type,value,display}],sections?,actions:[keys allowed]}` |
| GET | `/{module}/{id}/form` (edit) & `/{module}/form` (create) | `{fields:[field+value]}` |
| POST | `/{module}` | proxy `store` → `{message, id?}` / 422 `{message, errors}` |
| PUT | `/{module}/{id}` | proxy `update` |
| DELETE | `/{module}/{id}` | proxy `destroy` |
| POST | `/{module}/{id}/action/{action}` (`id` = `_` untuk aksi tanpa baris) | proxy aksi |
| GET | `/{module}/options/{field}?q=` | `{data:[{value,label}]}` |

Serialisasi field (schema): `{key,label,type,required,readonly,help,placeholder,options:[{value,label}]?,remote:bool,multiple:bool,min,max,show_if:{field,op,value}?,input}`.
Nilai di detail: `value` mentah + `display` string siap tampil (uang "Rp 150.000", tanggal "13 Nov 2026 14:05", select → label).

Error: 403 `{message}` tanpa akses; 404 modul tak ada; 422 validasi (dari web, dipetakan balik ke key field bila `input` beda).

`WebProxy::call(User $u, string $route, array $params, array $input, array $files, string $method)`:
membuat `Request` internal ke route web (`route($name,$params,false)`), set user di guard `web`,
header `Accept: application/json` + `X-Requested-With: XMLHttpRequest`, CSRF dilewati (atribut internal),
jalankan lewat `app(Kernel)->handle`. Hasil: 2xx/3xx → sukses (pesan dari JSON `message` atau flash
`success`/`error` di session); 422 → errors; 403/404 diteruskan. Flash `error` → 422 dengan pesan itu.

`WebMenu::forApp` menambahkan `native: "<module key>"` pada item yang route-nya ada di `menuRoutes()` modul
dan user boleh melihatnya.

### Tambahan implementasi (hanya field baru — bentuk di atas tetap)
- Throttle: baca `throttle:120,1,staff-m`, tulis `throttle:60,1,staff-mw` (counter terpisah dari endpoint lain).
- Konteks perusahaan: tiap endpoint menjalankan logika `SetCompanyContext` untuk user API (sama dengan web).
- Serialisasi field menambah `default` (nilai awal form create) dan `badge` (`{value: tone}`, opsional).
- `schema.list.sort` = `{field, dir, options:[{key,label}]}`; `schema.list.searchable` = bool.
- `schema.form` = `{fields, create_fields:[key], edit_fields:[key]}` — `null` bila user tidak boleh create/edit.
- `schema.actions[]` / `detail.action_items[]` = `{key,label,icon,tone,confirm,scope:"row"|"global",fields:[field]}`
  (`action_items` = aksi yang boleh untuk baris tsb, label bisa dinamis mis. "Aktifkan"/"Nonaktifkan").
- Detail menambah `can:{edit,delete}` per baris. Form menambah `mode: "create"|"edit"`.
- Body tulis (POST/PUT/aksi): nilai per **key field** di root JSON (atau multipart untuk file); boleh juga dibungkus
  `data:{...}`. Toggle boleh `true/false/1/0`. Create sukses → **201** `{message, id?}`; update/hapus/aksi → 200.
- Field yang tidak dikirim tidak diteruskan ke web — untuk update kirim seluruh nilai form (web memvalidasi ulang).
- CSRF: sub-request memakai store sesi baru yang `_token`-nya diisi lebih dulu, lalu token yang sama dikirim di
  input `_token` + header `X-CSRF-TOKEN` → `ValidateCsrfToken` lolos dengan jalur normal (tidak ada pengecualian
  route; request web biasa tetap wajib token). Dijalankan lewat `app(Kernel)->handle` → middleware global
  (TrimStrings, ConvertEmptyStringsToNull) + grup `web` + `auth`, `menu.access`, binding — identik form web.
- Setelah sub-request: `request` container, router current route, guard (`sanctum` + user), store sesi, Redirector,
  koneksi DB & `CompanyContext` dipulihkan; file/row sesi sementara dihapus.
- Hasil `WebProxy::call` = `['status','ok','message','errors','redirect','data']`. Redirect ke `/login` → 403.

### API modul (untuk agen modul)
```php
// Wajib
public function key(): string;
public function menuRoutes(): array;                       // ['settings.zones']
public function query(User $user, Request $request): Builder;   // salin scope index web
public function row(Model $model): array;                  // {id,title,subtitle,badge?,meta?,avatar?}
// Opsional (default di AppModule)
public function title(): string; public function icon(): string; public function permission(): string;
public function canView(User $u): bool; public function canWrite(User $u): bool;      // default canMenu/canEdit
public function allows(string $ability, Model $m): bool;   // 'edit'|'delete'|key aksi per baris
public function listFields(): array; public function detailFields(): array; public function formFields(): array;
public function filters(): array; public function searchable(): array;
public function defaultSort(): array; public function sortable(): array;               // ['name'=>'Nama']
public function detail(Model $m): array;                   // ['fields'=>..., 'sections'=>[...]]
public function routes(): array;                           // store/update/destroy (+show/edit untuk ambil id)
public function routeParams(Model $m): array;              // default [$m->getRouteKey()]
public function formValues(Model $m): array;
public function toWebInput(array $data, string $mode, ?Model $m = null): array;      // mode create|edit
public function extraInput(string $mode, ?Model $m, array $data): array;            // hidden input web
public function actions(): array;                          // Action[]
public function options(string $field, string $q): array;  // $this->user tersedia
```
`Field` tambahan: `->on('create'|'edit')`, `->value(fn($m))`, `->display(fn($v,$m))`, `->apply(fn($q,$v))` (filter),
`->toInput(fn($v))`. `Action`: `make(key,label)->route()->method()->icon()->tone()->confirm()->global()
->permission('view'|'edit')->fields([...])->params(fn($m))->input(fn($m,$data))->visible(fn($m,$u))->labelUsing(fn($m))`.

Modul referensi: `app/AppModules/Reference/` — `ComplaintTypeModule` (Jenis Gangguan) & `ZoneModule` (Zona).
Uji: `scratchpad/absentest/native.php`.

## Android (`android-staff/`)
Paket `id.pgt.staff.ui.engine`:
- `ModuleListScreen(module, title)` — TabHeader/BackTopBar, cari, chip filter, daftar paging (LazyColumn
  ListRow + badge), FAB tambah bila `can.create`, pull-to-refresh.
- `ModuleDetailScreen(module, id)` — kartu field (label/nilai), section, tombol aksi, edit/hapus.
- `ModuleFormScreen(module, id?)` — render field per tipe (komponen form sama dengan LeaveFormScreen),
  `show_if`, select remote (bottom sheet + cari), upload file/foto, lokasi (GPS), validasi wajib di klien,
  error 422 ditempel di field.
- Menu tab: item ber-`native` → ModuleListScreen; selain itu WebScreen (fallback).

Rute: `m/{module}`, `m/{module}/{id}`, `m/{module}/form?id={id}`.

## Hook tambahan

Semua opsional & aditif — modul lama (dan trik/workaround-nya) tetap jalan tanpa diubah. Nama hook sengaja
tidak memakai `applySearch`/`summary`/`tab` karena nama itu sudah dipakai helper protected/private di modul
grup (ProspectBase::applySearch, SettingsPage::summary, TechnicianReportModule::tab) — **jangan** memberi
nama method modul `handleSearch`, `listSummary`, `tabLabel`, `updateMethod`, `destroyMethod`, `acceptJson`
untuk keperluan lain.

| hook / API | default | arti |
|---|---|---|
| `handleSearch(Builder $q, string $term): bool` | `false` | Terapkan pencarian `q` sendiri lalu kembalikan `true` → pencarian generik `searchable()` dilewati. `false` → generik jalan seperti biasa. Menggantikan trik `takeSearch()` (hapus `q` dari request) — trik lama tetap valid. |
| `updateMethod(): string` | `'PUT'` | Metode route web `update`: `PUT`/`PATCH`/`POST` (nilai lain → `PUT`). |
| `destroyMethod(): string` | `'DELETE'` | Metode route web `destroy`: `DELETE`/`POST` (nilai lain → `DELETE`). |
| `acceptJson(): bool` | `true` | `false` → WebProxy mengirim `Accept: text/html` tanpa `X-Requested-With` (seperti submit form biasa), untuk controller yang bercabang di `expectsJson()` dengan jalur JSON berbeda (mis. profil PPPoE). Error validasi dibaca dari sesi (redirect + `errors`) → tetap 422 `errors`. Berlaku untuk store/update/destroy/aksi modul tsb. |
| `listSummary(Builder $q, User $u): array` | `[]` | Ringkasan angka di atas daftar. `$q` = clone query daftar **setelah** cari & filter. Item: `['label'=>..,'value'=>..,'display'?=>..,'type'?=>'money'\|'number'\|'text','tone'?=>..]` (`display` otomatis bila kosong: money → "Rp 1.500", angka → "1.500"). Respons daftar mendapat `summary:[{label,value,display,tone?}]` hanya bila tidak kosong. Trik lama "baris ringkasan" (baris `id: total`) tetap valid. |
| `tabLabel(): ?string` | `null` | Beberapa modul boleh mengklaim entri `menuRoutes()` yang sama. Bila **semua** pengklaim punya `tabLabel()`, mereka menjadi tab: schema tiap modul mendapat `tabs:[{key,label}]` (urutan registry, hanya yang boleh dilihat user, minimal 2), item menu `native` = modul tab pertama yang boleh dilihat. Tanpa `tabLabel()` perilaku lama: modul pertama yang dipakai, tanpa tab. |
| `Action::fieldValues(fn(Model $m) => [key => nilai])` | – | Prefill field aksi dari baris. Juga `Field::...->value(fn($m))` pada field aksi. Di detail, `action_items[].fields[]` mendapat `value` (hanya field yang punya sumber nilai; field lain tanpa `value` seperti dulu). Aplikasi mengisi dialog aksi dari `value`, lalu `default`. Trik lama (clone field + `default()` dari baris) tetap valid. |
| `Field::repeater('items','Item')->fields([Field...])` | – | Tipe `repeater`: nilai = `[{sub_key: nilai}]` (`->value(fn($m))` untuk nilai edit), schema field mendapat `fields:[sub-field]`, `min()/max()` = jumlah baris. Ke web dikirim `items[i][sub_input]` (sub-field memakai `inputName()` + konversi tipenya; readonly dilewati). Error web `items.0.description` dipetakan ke `items.0.<sub_key>`. Display detail: satu baris per item ("Kabel · Rp 25.000"). File/foto di dalam repeater tidak didukung. |
| `Registry::register(Class::class)` / `Registry::flush(bool $forgetRegistered=false)` | – | Daftarkan modul saat runtime (uji); `flush()` membangun ulang peta. |
| `Registry::keysForRoute($entry)` / `Registry::siblings($key)` | – | Semua modul pengklaim entri menu / tab bersaudara. |

**Menu `route@from`.** Entri `menuRoutes()` `'route@from'` hanya cocok dengan item `WebMenu` yang `route` **dan**
`from`-nya sama; entri biasa (`'prospects.index'`) hanya cocok dengan item **tanpa** `from`. `permission()` default,
`title()`/`icon()` default (item menu) membuang/menyocokkan `@from`. `native` tetap = key modul (modul tahu variannya
sendiri; `from` tidak diteruskan).

**Urutan (sort).** Kolom sort di-qualify nama tabel hanya bila memang kolom tabel model
(`Schema::getColumnListing`, di-cache per proses); alias `addSelect`/`selectRaw ... as x`/`withCount` dan kolom bertitik
dipakai apa adanya. `sortable()` dasar tidak crash bila `defaultSort()` = `[]` (hasil `[]`).

**Sensor Nominal.** Bila `User::hidesNominal()` (per user atau role, sama dengan web): field `money` di detail →
`value: null`, `display: "Rp ••••"`; teks ber-"Rp 150.000" di baris (title/subtitle/meta/badge), field & section detail,
dan `summary` disensor jadi "Rp ••••" (value null). Form tidak disensor (nilai dibutuhkan untuk simpan, web juga hanya
memburamkan input).

**Flash gagal dari web (WebProxy).** Selain `errors` (ViewErrorBag) dan `error`: `dup_errors` (daftar "data sudah
terdaftar", LeadController/SalesPortal) → 422 `{message:"Data sudah terdaftar: ...", errors:{duplicate:[...]}}`;
`warning` **tanpa** `success` → 422 dengan pesan warning; `warning` + `success` (mis. WA gagal setelah simpan) tetap sukses.

**Filter di detail.** `GET /{module}/{id}` boleh membawa `f[...]` daftar (aplikasi meneruskan filter daftar terakhir)
— modul yang membaca filter di `query()` (periode laporan, reseller, dsb.) mendapat konteks yang sama.

**Guard Spatie.** Selama request `/api/staff/m/*` (middleware controller), guard default = `web` berisi user token
yang sama, lalu dipulihkan ke `sanctum` sesudahnya. Relasi Spatie yang bergantung guard default
(`Role::withCount('users')`, `$role->users()`) jadi berfungsi; `auth()->user()`/`$request->user()` tetap user token.
Trik subquery `model_has_roles` (RoleModule) tetap valid.

Android: `ModuleListScreen` menampilkan `summary` sebagai kartu angka di atas daftar dan `tabs` sebagai TabRow
(berganti key modul; buka detail/tambah memakai modul tab aktif); detail meneruskan filter daftar terakhir;
dialog aksi terisi dari `value`; form merender `repeater` (kartu per baris, tambah/hapus, validasi min/max & sub-field,
error 422 per baris). Uji: `scratchpad/absentest/native_hooks.inc.php` (di-include `native.php`).

## Hook tambahan (2)

Juga opsional & aditif (modul lama tidak berubah). Uji: `scratchpad/absentest/native_hooks2.inc.php`
(di-include `native_hooks.inc.php`) + blok Portal di `native_portal.php`.

| hook / API | default | arti |
|---|---|---|
| `Field::make('photos','Foto')->type('image'\|'file')->multiple()` | – | **Banyak file.** Schema `multiple: true` (+ `removable`), `max()` = jumlah file maksimum. Aplikasi mengirim multipart `photos[]` (boleh `photos[i]`; satu file pun dijadikan daftar) → web menerima `<input>[]` (array `UploadedFile`), baik di form (store/update) maupun aksi. Nilai (detail/form edit) = daftar `[{url, value, name?}]` (URL teks juga diterima → `{url, value: url}`; item kosong dibuang); display detail "N foto"/"N file". Error web `photos.0` / `photos` → field `photos`. |
| `->removeInput('remove_photos')` (file `multiple`) | – | File lama boleh dihapus di aplikasi (`removable: true`). Aplikasi mengirim `<key>__remove` = daftar `value` item lama yang dihapus (JSON array atau multipart `photos__remove[]`) → web `remove_photos[]`. Tanpa `removeInput` file lama hanya ditampilkan. |
| `AppModule::companies(User $u): array` | `[]` | **Gabung DB perusahaan A & B** (padanan `CompanyMerge::collect`). Kembalikan nama koneksi (mis. `self::allConnections()` = selalu kedua DB, atau `self::mergedConnections()` = hanya untuk staf bersama/`isSharedStaff()` — pola `if ($ctx->isSharedStaff())` controller web). Single-company (`APP_SINGLE_COMPANY`) → hanya `mysql` → tidak ada gabung. Bila >= 2 koneksi terdaftar: `query()` + cari + filter dijalankan per koneksi dengan **koneksi default DB diganti** (konteks perusahaan tidak diubah; model tanpa `$connection` tetap ikut koneksi itu, eager/lazy load juga), hasil digabung, diurutkan di memori (kolom sort aktif, lalu key; null terkecil, teks tanpa beda huruf, tanggal per waktu) dan di-paginate. `listSummary()` dijalankan per koneksi; nilai angka dijumlah per posisi item (display dihitung ulang), lainnya dari koneksi pertama. Baris dari `mysql_b` mendapat id `"b:<id>"` (klien wajib URL-encode id di path → `b%3A<id>`; aplikasi sudah memakai `Uri.encode`); detail/form/ubah/hapus/aksi dengan id itu berjalan di **konteks perusahaan B** (DB default `mysql_b` + `CompanyContext` B, sama dengan `?c=b` web; WebProxy otomatis mengirim `c=b` untuk staf bersama). Model yang di-pin ke satu koneksi (`$connection = 'mysql'`, mis. `SalesLead`, `InstallationRequest`) **jangan** digabung (web juga tidak — hasil dobel). Keputusan gabung diambil sekali per request. Koneksi DB default & konteks perusahaan dipulihkan setelah tiap request `/api/staff/m/*`. |
| `routes()['store'] = [routeName, fn(array $data) => params]` | – | Route tambah yang butuh parameter dari isian form (mis. `teknisi.my-items.submit` `{item}`). `$data` = isian aplikasi per key field. `route('store')` tetap mengembalikan nama route; `storeParams($data)` = parameter. Field yang hanya untuk parameter boleh dibuang dari input web di `toWebInput()`. |
| judul/ikon default (`menuItem()`) | – | Dicari di `WebMenu::admin`, lalu `WebMenu::staffPortal` (teknisi, gudang, sales) dan `WebMenu::reseller` — modul portal tidak perlu override `menuItem()`/`title()`/`icon()` bila item menunya ada. Daftar item dibangun sekali per request (atribut request), cache per instance. |

**Tanpa cache statis antar request.** Modul (dan helper grup) **tidak boleh** menyimpan data di properti/variabel
`static` (mis. `static $cache`, `private static array $x`) yang bergantung user/request/DB: worker PHP (queue,
Octane, uji satu proses) memakai ulang proses yang sama, sehingga data user/perusahaan sebelumnya bocor. Pakai properti
instance (`Registry::get()` membuat instance baru per request) atau atribut request (`$this->request->attributes`).
Statis hanya untuk konstanta/data yang benar-benar global (daftar label, skema kolom). Contoh: `Reseller\ResellerModule::resellerFor()`
meng-cache reseller per user id di atribut request (fallback properti instance bila belum ada request ter-bind);
`flushResellers()` kini no-op, dipertahankan untuk kompatibilitas uji lama.

Android: field file/foto `multiple` → galeri pilih banyak + kamera (tambah satu per satu), thumbnail tiap file (baru &
tersimpan), hapus per item (file lama hanya bila `removable`), batas `max`, dikirim multipart `key[i]` (+ `key__remove[]`);
detail menampilkan galeri thumbnail (nilai `[{url}]` atau `[url]`).

## Halaman native (AppPage) — dashboard, grafik, peta, monitor live, konsol, pratinjau

Untuk menu web yang **bukan daftar CRUD**. `App\AppModules\AppPage` (turunan `AppModule`, didaftarkan di
`<Grup>/Registry.php` seperti modul). Hak akses (`permission()`/`canView`/`canWrite`), `filters()`, `menuRoutes()`,
`actions()` (**global**, diteruskan ke route web asli lewat WebProxy) sama dengan modul. Isi = `blocks()`.

- `GET /api/staff/m/{key}/page?f[..]=` → `{key,title,icon,page:true,refresh:int|null,filters:[field+value],actions:[aksi global],can:{edit},blocks:[...]}`
- Aksi: `POST /api/staff/m/{key}/_/action/{aksi}` (sama dengan aksi global modul; 200 `{message}` / 422 `{message,errors}`).
- `GET /api/staff/m` → tiap modul punya `page: bool`.
- Item menu: `native_page: "<key>"` (bukan `native`, agar APK lama tetap WebView). Layar bawaan aplikasi:
  `native_screen: "absen"` (`WebMenu::APP_SCREENS`).
- Uang: `$this->rupiah($v)` (Sensor Nominal ikut). Angka: `self::num($v)`. Filter aktif: `$this->filterValue('key', default)`.

Blok (semua kunci opsional kecuali `type`; `title` = judul kartu; `tone` = `success|warning|danger|info|neutral|primary`):
| type | bentuk |
|---|---|
| `stats` | `{items:[{label, value, display, icon?:"fa-…", tone?, hint?, link?}]}` — kartu angka (grid 2 kolom) |
| `chart` | `{chart:"line"\|"bar"\|"pie"\|"donut", labels:[..], series:[{name, data:[num], tone?}], money?:bool, height?:int}` |
| `table` | `{columns:[{key,label,align?:"start"\|"end"}], rows:[{<key>: "teks tampil"}], empty?:"teks"}` |
| `list` | `{items:[{title, subtitle?, meta?, badge?:{label,tone}, icon?, link?}], empty?}` |
| `kv` | `{items:[{label, display, tone?}]}` — pasangan label/nilai |
| `map` | `{height?:int, center?:{lat,lng}, zoom?:int, markers:[{lat,lng,title,subtitle?,tone?,icon?,link?}], lines:[{points:[[lat,lng],...], tone?, label?}], fit?:bool}` — peta OSM (osmdroid) |
| `text` | `{text, tone?}` — paragraf/catatan (baris baru dipertahankan) |
| `html` | `{html, height?}` — pratinjau HTML statis (template invoice/isolir), dirender lokal tanpa navigasi |
| `console` | `{lines:["..."], height?}` — teks monospace (log/terminal/hasil perintah) |
| `progress` | `{items:[{label, value:0-100, display?, tone?}]}` — bar (CPU/RAM/disk, kuota) |
| `image` | `{url, height?}` |
| `actions` | `{items:["<key aksi global>", ...]}` — tombol aksi di posisi tertentu (selain di app bar) |

`link` (stats/list/map) = `{module:"<key>", id?:"<id>", f?:{..}}` → buka daftar/detail modul native, atau
`{page:"<key>", f?:{..}}` → buka halaman native lain. Tanpa `link` → tidak bisa diklik.
`refresh()` (detik) → aplikasi memuat ulang otomatis selama layar terbuka (monitor live). Blok `null` dibuang.

**Unduh berkas (aksi `download`).** `GET /api/staff/m/{key}/{id}/download/{aksi}?<isian aksi>` (grup baca, throttle
`staff-m`; `id` = `_` untuk aksi global — halaman native & aksi global modul; `b:<id>` → konteks perusahaan B seperti
aksi). Aturan sama dengan `POST .../action/{aksi}`: aksi harus `->download()` (selain itu 404), `actionAllowed`
(`permission` default `view`), `visible()`/`allows()` per baris. Route web dijalankan lewat `WebProxy::raw()` (sub-request
sama dengan `call()`, header `Accept: */*` + `X-Requested-With`; isian sebagai query untuk GET) dan respons berkas
(`BinaryFileResponse`/`StreamedResponse` di-buffer selagi konteks sub-request aktif; file sementara `deleteFileAfterSend`
dihapus) diteruskan: **200 + body + `Content-Type` + `Content-Disposition`** (tanpa nama file → `attachment;
filename="<key>-<aksi>-<waktu>.<ext>"`), `Cache-Control: no-store`. Bukan berkas → JSON: redirect ke `/login` atau
HTML login → 403 `{message}`; flash `error`/validasi → 422 `{message,errors}`; redirect sukses/JSON tanpa berkas →
422 "Tidak ada berkas untuk diunduh."; 404/500 diteruskan. Aplikasi: tombol aksi `download: true` → GET dengan Bearer,
simpan ke Download (MediaStore, nama dari `Content-Disposition`), lalu buka dengan aplikasi lain (FileProvider).
Uji: `scratchpad/absentest/native_pages_eng.php`.
