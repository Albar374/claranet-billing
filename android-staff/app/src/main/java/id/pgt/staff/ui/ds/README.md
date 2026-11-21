# Design system `id.pgt.staff.ui.ds` — Premium 1.6.0 (berbasis Tamagui v5) untuk Compose

Struktur & API Tamagui (warna 12 langkah, tema per level, spacing, perilaku press/focus) dalam
Jetpack Compose murni, dinaikkan ke level **hyper premium** pada 1.6.0 dengan prinsip taste-skill:
satu sistem, kartu "barely there" (satu tingkat di atas halaman + garis rambut), hierarki tipografi
tegas (display besar, tracking negatif), satu aksen (biru brand `#0D74CE`), mikro-interaksi tenang
("step & press": turun 1dp + skala 0.975), tanpa overshoot. Efek 3D berat ada di paket
`id.pgt.staff.ui.ds.motion` (README sendiri) — komponen DS menyediakan `modifier` sebagai slot.

## Yang baru di 1.6.0 (ringkas)
- **Font**: Plus Jakarta Sans (heading/display 600/700/800) + Inter (body 400/500/600/700, `tnum`),
  SIL OFL 1.1, statis + subset Latin → ±600 KB (`res/font`, lisensi di `res/raw/ofl_*.txt`).
- **Warna**: netral slate dingin (ink `#0D1220`, tak pernah #000). Terang: halaman `#F4F6F9`, kartu putih.
  Gelap: halaman `#050608` (hitam pekat), kartu `#111419`, permukaan naik bertahap. Biru `solid` gelap = brand
  `#0D74CE` (teks putih 4.77:1). Semua pasangan teks diverifikasi ≥4.5:1 (`scratchpad/ds-fonts/contrast.py`).
- **Kedalaman**: bayangan berlapis ambient+key ber-tint navy (`shadow.xs/sm/md/lg`, `shadow.glow(color)`),
  garis rambut 1dp, sorotan tepi atas (`Modifier.tgTopHighlight`), token kaca (`glass`, `glassBorder`).
- **Komponen**: tombol lebih ramping (visual 40dp, sentuh 48dp) dengan gradien + sorotan + bayangan cahaya;
  `TgCardVariant` (Default/Elevated/Glass/Outlined/Filled), radius kartu 20; input dengan cincin fokus lembut
  beranimasi; `TgBottomNav` pil kaca melayang + indikator spring; `TgTopBar(collapseFraction)` large title
  yang melipat; dialog spring + scrim halus; toast kaca; skeleton shimmer; empty state ilustrasi gradien;
  `TgSwitch(contentDescription)`.

## Aturan pakai (WAJIB untuk layar)
1. Ambil token lewat `TgTheme.colors / .type / .shadow` dan objek `TgSpace`, `TgSize`, `TgRadius`
   — **jangan** menulis warna hex / ukuran font manual di layar.
2. Latar halaman = `TgTheme.colors.page` (kanvas `#F4F6F9` / `#050608`). Komponen (kartu, grup, input) memakai
   satu tingkat di atasnya (`background` / `surfaceRaised`) + garis rambut `hairline` — tampilan premium "barely there".
   Tepi konten layar = `TgSpace.screenEdge` (20dp) di semua layar; jarak antar kartu `TgSpace.cardGap` (12dp).
3. Teks utama `colors.color`, teks sekunder `colors.colorMuted` ($gray11). Status/warna lewat `TgTint`.
4. Aksi utama = `TgButton(theme = TgTint.Blue, solid = true)` — **satu** tombol pekat per tampilan; sekunder =
   `variant = Outlined`; destruktif = `theme = TgTint.Red` (+ `solid` untuk konfirmasi).
7. Hierarki tipe: satu `type.display`/`displaySmall` per layar (hero), judul seksi `h5/h6`, teks baca ≥15sp
   (`paragraph`), teks abu (`colorMuted`) hanya untuk label/meta. Angka (jam, rupiah, hitungan) pakai
   `type.tabular` / `type.stat()`.
8. 3D/parallax/tilt: pakai paket `ui.ds.motion` lewat parameter `modifier` komponen; DS sendiri hanya memakai
   animasi standar Compose (warna, skala, translasi, spring) yang murah.
5. Semua komponen interaktif sudah: area sentuh ≥48dp, `Role` semantics, cincin fokus, state disabled.
   Ikon-tanpa-teks WAJIB `contentDescription` (`TgIconButton` memintanya).
6. Material3 yang masih dipakai otomatis serasi (colorScheme/typography/shapes dipetakan dari token), tapi
   untuk layar baru pakai komponen Tg* di bawah.

## Token
| API | isi |
|---|---|
| `TgTheme(dark) { }` | root tema (dipanggil oleh `StaffTheme`) + MaterialTheme terpetakan; membungkus `TgMotionProvider` (reduce motion sistem → `LocalTgMotionEnabled`), dipakai juga oleh shimmer TgSkeleton & indikator TgBottomNav |
| `TgTheme.colors: TgColors` | `page, background(+Hover/Press/Focus), borderColor(+…), color, colorMuted, placeholderColor, outlineColor, separator, overlay, shadowColor, shadows[0..7]`, `color(n)` = $colorN, `tint(TgTint)` → `TgTintSet` |
| `TgTintSet` | `palette` (12), `c(n)`, tema `base`, `surface1` (Input/badge), `surface2` (Button tema lama), `solid` (isi pekat) — masing-masing `TgThemeColors` (background/hover/press/focus, border…, color…, placeholder, outline) |
| `TgTint` | Neutral, Accent (hitam/putih terbalik), Gray, Blue, Red, Green, Yellow, Orange, Purple, Pink, Teal |
| `TgTheme.type: TgType` | `h1…h6`, `body(1..12)`, `heading(1..12)`, `label(n)` (600), `paragraph` ($4), `small` ($3), `caption` ($1), `tabular` |
| `TgSpace` | `s0…s10` (`s3_5` = 16dp, `s4` = 18dp …) |
| `TgSize` | `s0…s16`, `touch` = 48dp |
| `TgRadius` | `r0…r12` (r4 = 9, r5 = 10, r6 = 16), `full` |
| `TgShapes` | `r2…r6`, `pill`, `sheetTop` |
| `TgTheme.shadow` | `sm` (card elevate), `md` (toast), `lg` (dialog); `Modifier.tgShadow(spec, shape)` |
| `TgControlSize` | `S2…S6`: `height` 28/36/44/52/64 (input/select), **`buttonHeight` 28/34/40/46/56** (tombol, visual), `radius` 7/9/12/14/16 |
| `TgZIndex` | z0…z5 |
| **Premium 1.6.0** | |
| `TgTheme.colors` (tambahan) | `surfaceRaised` (kartu elevated/dialog/sheet/input), `hairline` (garis 1dp), `highlight` (sorotan atas), `glass` + `glassBorder` (kaca), `brand` (#0D74CE), `brandGradient` (3 stop, teks putih ≥4.5:1), `brandGlow`, `pageGradient` (latar halaman bergradasi halus) |
| `TgTheme.type` (tambahan) | `display` (52/54, 800, −3.5%), `displaySmall` (36/40, 800, −3%), `stat(step)` (angka tabular display); heading = Plus Jakarta Sans dgn tracking −1…−3%; body/label = Inter |
| `TgFonts` | `text` (Inter), `display` (Plus Jakarta Sans) |
| `TgTheme.shadow` | `xs` (thumb/chip), `sm` (kartu elevated), `md` (toast, bottom nav), `lg` (dialog/sheet), `glow(color, elevation)`; tiap spec = key + ambient (`TgShadowSpec(elevation, color, ambientElevation, ambientColor)`) |
| `TgRadius` (tambahan) | `card` 20, `panel` 28 (dialog/sheet), `control` 12 |
| `TgShapes` (tambahan) | `card`, `panel`; `sheetTop` kini 28 |
| `TgSpace` (tambahan) | `cardPadding` 20, `screenEdge` 20, `cardGap` 12 |
| `TgEase` | `standard` cubic(.2,.8,.2,1), `enter` cubic(.22,1,.36,1); durasi `PRESS` 90, `IN` 150, `OUT` 120, `PANEL` 200, `SLIDE` 240 |
| Modifier | `tgShadow(spec, shape)` (berlapis), `tgTopHighlight(shape, color)` |

## Komponen
| Komponen | Signature ringkas | Kapan dipakai |
|---|---|---|
| `TgButton` | `(text, onClick, modifier, theme=Neutral, solid=false, variant=Default\|Outlined\|Ghost\|Chromeless, size=S4, iconLeft, iconRight, enabled, loading, circular)` — visual 40dp (S4), sentuh 48dp; solid = gradien + sorotan atas + bayangan cahaya; tekan = turun 1dp + skala 0.975 | semua tombol berteks |
| `TgButtonFrame` | sama, isi bebas `RowScope` | tombol kustom (mis. ikon + 2 baris) |
| `TgIconButton` | `(icon, contentDescription, onClick, theme, variant=Ghost, size, solid, enabled, tint, badge)` | aksi ikon di top bar / kartu |
| `TgCard` | `(modifier, onClick?, bordered=true, elevate=false, theme, radius=card(20), padding=20, onClickLabel, header?, footer?, variant: TgCardVariant?=null, content)`; `variant` = `Default` (garis rambut) / `Elevated` (bayangan berlapis) / `Glass` (kaca, di atas gradien/gambar) / `Outlined` / `Filled`; null = dari `elevate`/`bordered` | blok konten; `onClick` = kartu tekan |
| `TgInput` | `(value, onValueChange, placeholder, size, enabled, readOnly, isError, singleLine, leadingIcon, trailing, keyboardOptions/Actions, visualTransformation, contentDescription)` | input teks |
| `TgTextArea` | `(value, onValueChange, placeholder, minLines=3, maxLines=8, …)` | teks panjang |
| `TgLabel` | `(text, required)` | label kontrol |
| `TgField` | `(label, help?, error?, required) { kontrol }` | bungkus SEMUA isian form (label + bantuan + error terbaca TalkBack) |
| `TgSelect<T>` | `(options, selected, onSelect, label, placeholder, title, enabled, isError, size, leadingIcon)` | pilihan tunggal (buka sheet) — pengganti ExposedDropdownMenuBox |
| `TgSwitch` | `(checked, onCheckedChange, label?, enabled, theme=Accent, contentDescription?)` — tanpa `label` WAJIB beri `contentDescription` kecuali teks label sudah di baris yang sama & digabung | on/off |
| `TgCheckbox` | `(checked, onCheckedChange, label?, enabled, theme=Accent, size)` | persetujuan / multi-pilih |
| `TgRadio`, `TgRadioGroup<T>` | `(options, selected, onSelect, label, horizontal, enabled, theme)` | pilihan tunggal sedikit opsi |
| `TgTabs` | `(tabs: List<TgTabItem(label, icon?, count?)> \| List<String>, selected, onSelect, scrollable)` | tab konten (garis bawah) — pengganti TabRow/PrimaryTabRow/ScrollableTabRow |
| `TgSegmented` | `(options, selected, onSelect)` | filter 2–4 opsi (harian/mingguan…) |
| `TgSheet` | `(onDismiss, title?, snap=Fit\|Half) { isi }` + `TgSheetHandle()` | bottom sheet — pengganti ModalBottomSheet |
| `TgDialog` | `(onDismiss, title, description, icon, iconTheme, dismissOnOutside, actions?, content?)` | dialog berisi form/info |
| `TgAlertDialog` | `(title, onDismiss, confirmText, onConfirm, description, dismissText="Batal", destructive, loading, icon, content?)` | konfirmasi — pengganti AlertDialog |
| `TgToastState` / `rememberTgToastState()` / `BoxScope.TgToastHost(state, bottom=false)` / `LocalTgToast` | `scope.launch { state.show(title, message, tone, actionLabel) }` → Boolean | notifikasi singkat — pengganti Snackbar |
| `TgListItem` | `(title, subtitle, leading, trailing, chevron, onClick, enabled, titleMaxLines, subtitleMaxLines, selected)` | baris daftar / menu |
| `TgYGroup` | `(bordered, separators, radius) { item { TgListItem(…) } }` | daftar bersudut (menu, pengaturan) |
| `TgSeparator` | `(vertical=false, color)` | pemisah — pengganti HorizontalDivider |
| `TgAvatar` | `(name, size=40, theme=Blue, image?)` | foto/inisial pengguna |
| `TgBadge` | `(text, theme=Gray, icon?, solid)` | status, hitungan |
| `TgChip` | `(text, selected, onClick?, theme=Blue, icon?, onRemove?, enabled)` | filter — pengganti FilterChip/InputChip |
| `TgIconTile` | `(icon, theme, size=40, shape)` | ikon berlatar warna (menu) |
| `TgSpinner` | `(large=false, color)` | muat — pengganti CircularProgressIndicator |
| `TgProgress` | `(value: Float?, theme, height=8)`; null = indeterminate | progres — pengganti LinearProgressIndicator |
| `TgSkeleton` | `(modifier, height, shape, shimmer=true)` — kilau diagonal (fase draw) | placeholder muat |
| `TgTopBar` | `(title, subtitle, onBack?, large, insets?, divider, collapseFraction: (() -> Float)?, glass=false, actions)` — `large` + `collapseFraction` = judul besar `displaySmall` yang melipat saat gulir | bilah atas — pengganti TopAppBar |
| `TgBottomNav` | `(items: List<TgNavItem(label, icon, selectedIcon, badge)>, selected, onSelect, insets, floating=true)` — pil kaca melayang + indikator spring; `floating=false` = bilah datar | navigasi tab utama — pengganti NavigationBar |
| `TgEmptyState` | `(title, body, icon, theme, action?)` — ilustrasi lingkaran gradien + halo | data kosong / gagal |
| `TgSectionHeader` | `(title, subtitle, uppercase, action?)` | judul seksi |
| `TgAccordion` | `(multiple=false, initiallyOpen=emptySet()) { item(title) { isi } }` | FAQ, rincian yang bisa dilipat |
| `TgPopover` | `(expanded, onDismiss, anchor = { … }) { isi }` | panel kecil melayang di bawah pemicu (aksi cepat, form mini) — pengganti DropdownMenu berisi konten |
| `TgSlider` | `(value, onValueChange, valueRange=0f..1f, steps=0, enabled, theme=Neutral, contentDescription, onValueChangeFinished)` | nilai kontinu (radius, volume) — pengganti M3 Slider |
| `TgTooltip` | `(text) { anchor }` (muncul saat tekan lama) | label ikon tanpa teks (tetap beri contentDescription) |

Helper interaksi (internal/semipublik): `rememberTgInteraction(source)`, `Modifier.tgShadow`, `Modifier.tgTopHighlight`.

## Contoh premium
```kotlin
// Hero kartu brand (satu per layar) dengan angka tabular + kartu kaca
val c = TgTheme.colors
Box(Modifier.fillMaxWidth().clip(TgShapes.card).background(Brush.linearGradient(c.brandGradient)).padding(TgSpace.cardPadding)) {
    Column {
        Text("Jam kerja minggu ini", style = TgTheme.type.label(3), color = Color.White.copy(alpha = 0.85f))
        Text("38:45", style = TgTheme.type.stat(10), color = Color.White)
    }
}
TgCard(variant = TgCardVariant.Elevated, onClick = { … }) { … }

// Large title yang melipat
val list = rememberLazyListState()
TgTopBar("Absensi", large = true, collapseFraction = {
    if (list.firstVisibleItemIndex > 0) 1f else list.firstVisibleItemScrollOffset / 160f
})

// Sakelar tanpa label
TgSwitch(on, { on = it }, contentDescription = "Notifikasi")
```

## Pemetaan komponen lama → DS
| Lama | DS |
|---|---|
| `ui/components` `AppCard` | `TgCard` (AppCard sudah memanggilnya) |
| `PrimaryButton` / `SecondaryButton` | `TgButton(theme=Blue, solid=true, size=S5)` / `TgButton(variant=Outlined, size=S5)` |
| `ListRow` | `TgListItem` (di dalam `TgYGroup` bila berurutan) |
| `StatusBadge` / `toneColors` / `Tone` | `TgBadge(theme = tone.tint())` — `Tone.tint()` tersedia |
| `IconTile` / `Avatar` | `TgIconTile` / `TgAvatar` |
| `Banner` | tetap (`Banner`) — sudah gaya DS |
| `SectionTitle` | `TgSectionHeader` |
| `EmptyState` / `ErrorState` | `TgEmptyState` |
| `SkeletonBlock` / `LoadingSkeleton` / `FullScreenLoading` | `TgSkeleton` / tetap / `TgSpinner(large)` |
| `TabHeader` / `BackTopBar` | `TgTopBar(large=true)` / `TgTopBar(onBack=…, insets=statusBars)` |
| M3 `Button` / `TextButton` / `OutlinedButton` | `TgButton` (Default / `Chromeless` / `Outlined`) |
| M3 `IconButton` | `TgIconButton` |
| M3 `OutlinedTextField` | `TgField { TgInput(…) }` |
| M3 `ExposedDropdownMenuBox`+`DropdownMenuItem` | `TgSelect` |
| M3 `Switch` / `Checkbox` / `RadioButton` | `TgSwitch` / `TgCheckbox` / `TgRadioGroup` |
| M3 `TabRow`/`PrimaryTabRow`/`ScrollableTabRow`+`Tab` | `TgTabs` (scrollable=true untuk yang scrollable) |
| M3 `ModalBottomSheet` | `TgSheet` |
| M3 `AlertDialog` | `TgAlertDialog` / `TgDialog` |
| M3 `SnackbarHost` + `SnackbarHostState` | `TgToastHost` + `TgToastState` |
| M3 `FilterChip` / `InputChip` | `TgChip` |
| M3 `CircularProgressIndicator` / `LinearProgressIndicator` | `TgSpinner` / `TgProgress` |
| M3 `HorizontalDivider` | `TgSeparator` |
| M3 `NavigationBar`+`NavigationBarItem` | `TgBottomNav` |
| M3 `TopAppBar` | `TgTopBar` |
| M3 `DatePicker`/`TimePicker` | tetap Material (warna sudah dipetakan) |
| M3 `ExtendedFloatingActionButton` | `TgButton(theme=Blue, solid=true, iconLeft=…)` + `Modifier.tgShadow(TgTheme.shadow.md, …)` |
| M3 `Scaffold` | boleh tetap (containerColor = page) |
| M3 `Slider` | `TgSlider` |
| M3 `DropdownMenu` (konten bebas) | `TgPopover` |
| M3 `PlainTooltip`/`TooltipBox` | `TgTooltip` |

## Galeri (debug saja)
```
adb shell am start -n id.pgt.staff.debug/id.pgt.staff.MainActivity --es ds_gallery 1 [--es ds_theme dark] [--es ds_section button]
```
`ds_section`: colors (palet + token premium: gradien brand, kaca, bayangan xs–lg), headings (display, stat), text, button, card, surface, input, field, label, select, select-open, switch,
checkbox, radio-group, tabs, tabs-2, toggle-group, list-item, group, separator, avatar, badge, progress,
spinner, sheet, sheet-open, dialog, dialog-open, alert-dialog, alert-dialog-open, toast, toast-open, accordion,
popover, popover-open, slider, tooltip, bars (termasuk large title melipat via slider), empty-state.
`motion` = galeri modul motion/3D (`ui/ds/motion`, layar penuh).
`card` menampilkan semua `TgCardVariant` + Glass di atas gradien brand.
Gerbang `BuildConfig.DEBUG` di `ui/theme/Theme.kt` → tidak ada di rilis.

## Galeri preview layar (debug saja)
```
adb shell am start -n id.pgt.staff.debug/id.pgt.staff.MainActivity --es preview <nama|list> [--es preview_theme dark]
```
Entri berasal dari `ui/preview/PreviewRegistry.all: List<Pair<String, @Composable () -> Unit>>` (diisi koordinator
setelah merge). Satu entri ditampilkan full-screen dibungkus `StaffTheme(dark)`; `list` = daftar nama (ketuk untuk buka).
Hook sama dengan `ds_gallery` (di `StaffTheme`, `BuildConfig.DEBUG`); StaffTheme bersarang aman (hook hanya di yang terluar).
