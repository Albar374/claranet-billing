# `id.pgt.staff.ui.ds.motion` — motion & 3D premium (Compose murni)

Semua digambar Compose (graphicsLayer, drawWithCache/drawBehind, Brush, RenderEffect blur API 31+).
Tanpa dependency baru. State animasi dibaca di dalam lambda `graphicsLayer {}` / draw → tidak ada
recomposition per frame (kecuali `TgAnimatedCounter`, yang memakai AnimatedContent per digit).

## 0. Pasang sekali
```kotlin
TgTheme(dark) { TgMotionProvider { AppContent() } }   // di root
```
`TgMotionProvider` membaca `Settings.Global.ANIMATOR_DURATION_SCALE` (dan memantau perubahannya).
Skala 0 ("Remove animations") ⇒ `LocalTgMotion.current.reduced == true` dan `LocalTgMotionEnabled == false`:
tilt/parallax/loop/kubus mati, entrance & transisi jadi fade singkat, flip jadi crossfade, counter statis.
Tanpa provider, default = motion aktif.

## 1. Token
| API | Isi |
|---|---|
| `TgSprings.gentle()/snappy()/bouncy()` | entrance & kembali diam / respons sentuh / momen kecil (pakai hemat) |
| `TgDurations` | `PRESS 100, QUICK 160, MEDIUM 250` (= `TgMotion` DS), `SCREEN 320, ENTER 420, SHEEN 1100, STAGGER 45, STAGGER_MAX 8, FLOAT_PERIOD, AURORA_PERIOD, ORB_PERIOD` |
| `TgEasing` | `Emphasized` (0.16,1,0.3,1), `Exit`, `Standard`, `Linear` |
| `LocalTgMotion: TgMotionConfig(enabled, durationScale)` | `.reduced`, `.tween(ms)` (0 ms saat reduce) |
| `LocalTgMotionEnabled`, `rememberReduceMotion()`, `rememberAnimatorDurationScale()` | akses langsung |
| `rememberTgHaptics()` → `tick() / confirm() / reject() / longPress()` | haptik Compose |

## 2. Modifier & komponen
| API | Fungsi |
|---|---|
| `Modifier.tilt3d(maxDegrees=10f, shape, specular=true, enabled=true)` | miring mengikuti jari (maks ±12 dikunci), highlight specular bergerak, spring ke 0. Tidak mengonsumsi event. |
| `Modifier.pressDepth(interactionSource?, shape, restElevation=6.dp, pressedElevation=1.dp, pressedScale=0.97f)` | "step & press": bayangan turun + skala 0.97 + turun 1.5dp. Berikan `interactionSource` yang sama dgn `clickable`. |
| `Modifier.parallax(scrollState \| lazyListState, factor=0.4f, fade=false)` | hero bergeser lebih lambat dari scroll |
| `Modifier.flip3d(flipped)` / `TgFlipCard(flipped, modifier, front, back)` | balik kartu 180° (sisi belakang tidak tercermin) |
| `Modifier.floatIdle(amplitude=6.dp, periodMs, active)` | melayang halus; berhenti saat reduce / layar tidak RESUMED |
| `Modifier.shimmerSheen(key, shape, delayMs, durationMs)` | kilau diagonal SEKALI (ganti `key` untuk ulang) |
| `Modifier.enter3d(index, state?, key, distance=24.dp, degrees=12f)` | rotationX 12°→0 + fade + naik, stagger 45ms (maks 8 langkah) |
| `rememberTgEnterState()` | ingatan per daftar: item hanya beranimasi sekali; stagger hanya gelombang pertama |
| `TgStaggered(items, modifier, verticalArrangement, itemKey) { i, item -> }` | Column bertahap (daftar pendek) |
| `TgAnimatedCounter(value: Int/Long, modifier, style=h3, color, countUpOnStart=true, format)` | digit bergulir; TalkBack membaca nilai akhir |
| `tgScreenEnter(forward, reduce)` / `tgScreenExit(...)` / `tgScreenTransform(forward, reduce)` | transisi depth (scale+fade) untuk AnimatedContent / NavHost |
| `Modifier.tgScreenDepth(animatedVisibilityScope, forward, degrees=6f)` | tambahan rotationY tipis selama transisi |
| `Modifier.cubePage(pagerState, page, maxDegrees=60f)` / `TgCubeTabs(tabs, modifier, pagerState) { page -> }` | pager kubus 3D + TgTabs tersinkron |
| `Modifier.tgMeshGradient(colors?, base?, animate, periodMs, drift)` / `TgMeshGradient(...)` / `tgMeshColors()` | mesh gradien bergerak lambat (statis saat reduce) |
| `TgAuroraBackground(modifier, colors?, animate) { }` | mesh + pita cahaya + fade ke `page` di bawah (konten tetap kontras) |
| `TgOrb3D(modifier, size=120.dp, tint=Blue, floating=true, contentDescription) { logo }` | bola 3D bergradien + specular mengorbit + bayangan lantai |
| `TgGlassSurface(modifier, shape, blurRadius=24.dp, backdrop?) { }` | kaca: isi semi transparan + border highlight; `backdrop` di-blur API 31+, fallback lebih pekat |

## 3. Resep per pola
**Hero (login/beranda)** — satu momen per layar:
```kotlin
TgAuroraBackground(Modifier.fillMaxWidth().height(280.dp)) {
    Column(Modifier.align(Alignment.Center).parallax(scroll, 0.35f, fade = true)) {
        TgOrb3D(contentDescription = "Logo MySkynet") { Icon(logo, null) }
        Text("Selamat pagi, Andi", style = TgTheme.type.h3, modifier = Modifier.enter3d(1))
    }
}
```
**Kartu tekan** (menu, ringkasan):
```kotlin
val src = remember { MutableInteractionSource() }
Box(Modifier.pressDepth(src, shape).clickable(src, null, role = Role.Button) { haptics.tick(); onClick() }) { … }
// kartu hero/saldo: Modifier.tilt3d(shape = shape).shimmerSheen(shape = shape)
```
**List (LazyColumn)**:
```kotlin
val enter = rememberTgEnterState()
LazyColumn { itemsIndexed(items, key = { _, it -> it.id }) { i, it ->
    Row(Modifier.enter3d(i, enter, it.id)) { … } } }
```
**Statistik**: `TgAnimatedCounter(hadirHariIni, style = TgTheme.type.h2)`.
**Tab**: `TgCubeTabs(listOf("Harian","Mingguan")) { page -> … }` atau `Modifier.cubePage(pagerState, page)` di pager sendiri.
**Transisi layar**:
```kotlin
val reduce = LocalTgMotion.current.reduced
AnimatedContent(screen, transitionSpec = { tgScreenTransform(forward, reduce) }) { s ->
    Box(Modifier.tgScreenDepth(this, forward)) { Screen(s) } }
// NavHost: enterTransition = { tgScreenEnter(true, reduce) }, popEnterTransition = { tgScreenEnter(false, reduce) } …
```
**Sukses aksi** (absen tercatat): `haptics.confirm()` + `TgFlipCard` atau `shimmerSheen(key = recordId)`.

## 4. Kapan TIDAK dipakai
- `tilt3d`, `floatIdle`, `TgOrb3D`, `TgAuroraBackground`: **maks satu** per layar (hero). Jangan di item LazyColumn.
- Jangan tilt di form/input, peta osmdroid, kamera/face liveness, atau teks panjang — rotasi mengganggu keterbacaan.
- `enter3d` hanya untuk entrance pertama; jangan dipasang pada konten yang berubah tiap detik (jam, lokasi live).
- `TgAnimatedCounter` untuk angka ringkas (≤ 7 digit), bukan jam berjalan / uang yang diperbarui terus.
- `TgCubeTabs` untuk 2–4 tab konten setara; jangan untuk bottom nav utama.
- `TgGlassSurface` di atas latar bergradien/foto; di atas latar polos pakai `TgCard` biasa.
- `bouncy` hanya untuk momen kecil (flip/sukses), bukan navigasi.
- Selalu biarkan reduce motion bekerja: jangan bypass `LocalTgMotion`.

Demo: `MotionGallery()` (file `MotionGallery.kt`).
