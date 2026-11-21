package id.pgt.staff.ui.preview

import android.content.Context
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.remember
import androidx.compose.ui.Modifier
import androidx.compose.ui.tooling.preview.Preview
import id.pgt.staff.BuildConfig
import id.pgt.staff.data.AppJson
import id.pgt.staff.data.asText
import id.pgt.staff.data.ModuleAction
import id.pgt.staff.data.ModuleDetail
import id.pgt.staff.data.ModuleField
import id.pgt.staff.data.ModuleMetric
import id.pgt.staff.data.ModulePage
import id.pgt.staff.data.ModuleRow
import id.pgt.staff.data.ModuleSchema
import id.pgt.staff.data.PageData
import id.pgt.staff.ui.components.ErrorState
import id.pgt.staff.ui.components.LoadingSkeleton
import id.pgt.staff.ui.engine.ActionFormSheet
import id.pgt.staff.ui.engine.DeleteConfirmDialog
import id.pgt.staff.ui.engine.DetailData
import id.pgt.staff.ui.engine.DiscardDialog
import id.pgt.staff.ui.engine.EngineConfirmDialog
import id.pgt.staff.ui.engine.EngineEnv
import id.pgt.staff.ui.engine.FieldValues
import id.pgt.staff.ui.engine.LocalEngineEnv
import id.pgt.staff.ui.engine.ModuleDetailBody
import id.pgt.staff.ui.engine.ModuleDetailFrame
import id.pgt.staff.ui.engine.ModuleFormContent
import id.pgt.staff.ui.engine.ModuleFormState
import id.pgt.staff.ui.engine.ModuleListContent
import id.pgt.staff.ui.engine.ModuleListState
import id.pgt.staff.ui.engine.OptionSheet
import id.pgt.staff.ui.engine.PageContent
import id.pgt.staff.ui.engine.PageState
import id.pgt.staff.ui.theme.StaffTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.rememberTgToastState

/**
 * Pratinjau mesin modul/halaman native tanpa login & tanpa jaringan: JSON contoh mengikuti kontrak
 * `billing/docs/app-native-engine.md` (schema, daftar, detail, form semua tipe field, halaman semua tipe blok).
 * Nama: `engine-<layar>-<state>`.
 */
object EnginePreviews {
    val all: List<Pair<String, @Composable () -> Unit>> = listOf(
        p("engine-list-content") { Host { ListPreview(listState()) } },
        p("engine-list-search") { Host { ListPreview(listState(query = "budi", filters = mapOf("status" to "aktif"))) } },
        p("engine-list-loading") { Host { ListPreview(listState(rows = emptyList(), summary = emptyList(), loading = true)) } },
        p("engine-list-empty") { Host { ListPreview(listState(rows = emptyList(), summary = emptyList())) } },
        p("engine-list-filtered-empty") { Host { ListPreview(listState(rows = emptyList(), summary = emptyList(), filters = mapOf("status" to "isolir"))) } },
        p("engine-list-error") { Host { ListPreview(listState(rows = emptyList(), error = "Tidak dapat terhubung ke server. Periksa koneksi internet.")) } },
        p("engine-list-more-error") { Host { ListPreview(listState(moreError = true)) } },
        p("engine-list-filter-sheet") { Host { ListPreview(listState()); FilterSheetPreview() } },
        p("engine-list-confirm") { Host { ListPreview(listState()); ConfirmPreview(SampleSchema.actions.first { it.key == "sync" }) } },
        p("engine-list-action-sheet") { Host { ListPreview(listState()); ActionSheetPreview(SampleSchema.actions.first { it.key == "broadcast" }) } },
        p("engine-list-snackbar") { Host { ListPreview(listState(), toast = "Laporan_pelanggan.xlsx tersimpan di Download/${BuildConfig.APP_NAME}.") } },
        p("engine-detail-content") { Host { DetailPreview() } },
        p("engine-detail-loading") { Host { DetailStatePreview(loading = true) } },
        p("engine-detail-error") { Host { DetailStatePreview(loading = false) } },
        p("engine-detail-delete") { Host { DetailPreview(); DeleteConfirmDialog(SampleDetail.title, onConfirm = {}, onDismiss = {}) } },
        p("engine-detail-confirm") { Host { DetailPreview(); ConfirmPreview(SampleSchema.actions.first { it.key == "isolir" }) } },
        p("engine-detail-action-sheet") { Host { DetailPreview(); ActionSheetPreview(SampleSchema.actions.first { it.key == "suspend" }) } },
        p("engine-detail-running") { Host { DetailPreview(running = "aktifkan") } },
        p("engine-form-create") { Host { FormPreview(formState(creating = true)) } },
        p("engine-form-edit") { Host { FormPreview(formState(creating = false)) } },
        p("engine-form-errors") { Host { FormPreview(formState(creating = true, errors = true)) } },
        p("engine-form-sending") { Host { FormPreview(formState(creating = false, sending = true)) } },
        p("engine-form-loading") { Host { FormPreview(formState(creating = true, loading = true)) } },
        p("engine-form-error") { Host { FormPreview(formState(creating = true, loadError = "Gagal memuat form.")) } },
        p("engine-form-unavailable") { Host { FormPreview(formState(creating = true, unavailable = true)) } },
        p("engine-form-discard") { Host { FormPreview(formState(creating = false)); DiscardDialog(onDiscard = {}, onDismiss = {}) } },
        p("engine-form-select-sheet") { Host { FormPreview(formState(creating = false)); SelectSheetPreview(multiple = false) } },
        p("engine-form-multi-sheet") { Host { FormPreview(formState(creating = false)); SelectSheetPreview(multiple = true) } },
        p("engine-page-dashboard") { Host { PagePreview(pageState(SampleDashboard)) } },
        p("engine-page-monitor") { Host { PagePreview(pageState(SampleMonitor)) } },
        p("engine-page-loading") { Host { PagePreview(pageState(null, loading = true)) } },
        p("engine-page-error") { Host { PagePreview(pageState(null, error = "Gagal memuat halaman.")) } },
        p("engine-page-empty") { Host { PagePreview(pageState(AppJson.decodeFromString(PageData.serializer(), """{"key":"kosong","title":"Ringkasan Gudang","blocks":[]}"""))) } },
        p("engine-page-confirm") { Host { PagePreview(pageState(SampleDashboard)); ConfirmPreview(SampleDashboard.actionList.first { it.key == "reset" }) } },
    )
}

private fun p(name: String, content: @Composable () -> Unit): Pair<String, @Composable () -> Unit> = name to content

// ── Host & layar ─────────────────────────────────────────────────────────────

/** Sediakan [LocalEngineEnv] agar mesin tidak membaca deps() (tanpa login). Tema dipasang galeri / @Preview. */
@Composable
private fun Host(content: @Composable () -> Unit) {
    CompositionLocalProvider(LocalEngineEnv provides EngineEnv("https://demo.invalid")) { content() }
}

@Composable
private fun ListPreview(state: ModuleListState, toast: String? = null) {
    val snackbar = rememberTgToastState()
    if (toast != null) LaunchedEffect(toast) { snackbar.show("Berkas tersimpan", toast, tone = TgTint.Green, actionLabel = "Buka", durationMs = 600_000) }
    ModuleListContent(
        state = state, title = "Pelanggan", active = "pelanggan", running = null, toast = snackbar,
        onBack = {}, onTab = {}, onOpen = {}, onCreate = {}, onGlobalAction = {}, onSelectFilter = {}, onDateFilter = {},
    )
}

@Composable
private fun DetailPreview(running: String? = null) {
    val snackbar = rememberTgToastState()
    val data = DetailData(SampleSchema, SampleDetail)
    ModuleDetailFrame(data, deleting = false, toast = snackbar, onBack = {}, onEdit = {}, onDelete = {}) { m ->
        Box(m) { ModuleDetailBody(data, "1024", running, onAction = {}, onImage = {}, onFile = { _, _ -> }) }
    }
}

@Composable
private fun DetailStatePreview(loading: Boolean) {
    val snackbar = rememberTgToastState()
    ModuleDetailFrame(null, deleting = false, toast = snackbar, onBack = {}, onEdit = {}, onDelete = {}) { m ->
        if (loading) LoadingSkeleton(m)
        else Box(m.fillMaxSize().verticalScroll(rememberScrollState())) { ErrorState("Data tidak ditemukan atau sudah dihapus.", onRetry = {}) }
    }
}

@Composable
private fun FormPreview(state: ModuleFormState) {
    ModuleFormContent(state, "pelanggan", rememberScrollState(), onBack = {}, onSubmit = {})
}

@Composable
private fun PagePreview(state: PageState) {
    val snackbar = rememberTgToastState()
    PageContent(state, "Dashboard", running = null, toast = snackbar, onBack = {}, onLink = {}, onAction = {}, onSelectFilter = {}, onDateFilter = {})
}

@Composable
private fun ConfirmPreview(a: ModuleAction) = EngineConfirmDialog(a, onConfirm = {}, onDismiss = {})

@Composable
private fun ActionSheetPreview(a: ModuleAction) = ActionFormSheet("pelanggan", a, running = false, onDismiss = {}, onSubmit = { _, _ -> })

@Composable
private fun FilterSheetPreview() {
    val f = SampleSchema.list.filters.first { it.key == "paket" }
    OptionSheet(title = f.label, module = "pelanggan", field = f, multiple = false, selected = listOf("20"), allLabel = "Semua", onDismiss = {}, onPick = {})
}

@Composable
private fun SelectSheetPreview(multiple: Boolean) {
    val f = SampleFormFields.first { it.key == if (multiple) "layanan" else "paket_id" }
    OptionSheet(title = f.label, module = "pelanggan", field = f, multiple = multiple, selected = if (multiple) listOf("tv", "cctv") else listOf("20"), onDismiss = {}, onPick = {})
}

// ── State palsu ──────────────────────────────────────────────────────────────

private class FakeListState(
    override val schema: ModuleSchema?,
    override val rows: List<ModuleRow>,
    override val summary: List<ModuleMetric>,
    override val initialError: String?,
    override val loading: Boolean,
    override val moreError: Boolean,
    override val query: String,
    override val filters: Map<String, String>,
) : ModuleListState {
    override val refreshing = false
    override val loadingMore = false
    override val total = if (rows.isEmpty()) 0 else 248
    override val filterLabels = emptyMap<String, String>()
    override fun reload(silent: Boolean, pull: Boolean) {}
    override fun loadMore() {}
    override fun retryMore() {}
    override fun search(q: String) {}
    override fun setFilter(key: String, value: String?, label: String?) {}
}

private fun listState(
    rows: List<ModuleRow> = SampleList.data,
    summary: List<ModuleMetric> = SampleList.summary,
    loading: Boolean = false,
    error: String? = null,
    moreError: Boolean = false,
    query: String = "",
    filters: Map<String, String> = emptyMap(),
): ModuleListState = FakeListState(if (loading) null else SampleSchema, rows, summary, error, loading, moreError, query, filters)

private class FakeFormState(
    override val values: FieldValues,
    override val fields: List<ModuleField>,
    override val loading: Boolean,
    override val loadError: String?,
    override val unavailable: Boolean,
    override val sending: Boolean,
    override val error: String?,
    override val editing: Boolean,
) : ModuleFormState {
    override val title = "Pelanggan"
    override fun load() {}
    override fun submit(context: Context) {}
}

private fun formState(
    creating: Boolean,
    errors: Boolean = false,
    sending: Boolean = false,
    loading: Boolean = false,
    loadError: String? = null,
    unavailable: Boolean = false,
): ModuleFormState {
    val fields = if (creating) SampleFormFields.map { it.copy(value = null) } else SampleFormFields
    val values = FieldValues().apply { init(fields, creating) }
    if (errors) {
        values.validate(fields, editing = false)
        values.applyErrors(mapOf("email" to "Format email tidak valid.", "items.0.qty" to "Jumlah minimal 1."))
    }
    return FakeFormState(
        values, if (unavailable) emptyList() else fields, loading, loadError, unavailable, sending,
        if (errors) "Periksa kembali isian yang ditandai." else null, editing = !creating,
    )
}

private class FakePageState(override val data: PageData?, override val loading: Boolean, override val error: String?) : PageState {
    override val refreshing = false
    override val filters: Map<String, String> = data?.filters.orEmpty().mapNotNull { f -> f.value.asText().ifBlank { null }?.let { v -> f.key to v } }.toMap()
    override val filterLabels = emptyMap<String, String>()
    override fun load(silent: Boolean, pull: Boolean) {}
    override fun setFilter(key: String, value: String?, label: String?) {}
}

private fun pageState(data: PageData?, loading: Boolean = false, error: String? = null): PageState = FakePageState(data, loading, error)

// ── JSON contoh ──────────────────────────────────────────────────────────────

private val SampleSchema: ModuleSchema by lazy {
    AppJson.decodeFromString(
        ModuleSchema.serializer(),
        """
        {
          "key": "pelanggan", "title": "Pelanggan", "icon": "fa-users",
          "can": {"view": true, "create": true, "edit": true, "delete": true},
          "tabs": [{"key": "pelanggan", "label": "Pelanggan"}, {"key": "calon", "label": "Calon"}, {"key": "berhenti", "label": "Berhenti"}],
          "list": {
            "searchable": true,
            "filters": [
              {"key": "status", "label": "Status", "type": "select", "options": [{"value": "aktif", "label": "Aktif"}, {"value": "isolir", "label": "Isolir"}, {"value": "berhenti", "label": "Berhenti"}]},
              {"key": "paket", "label": "Paket", "type": "select", "options": [{"value": "10", "label": "Home 10 Mbps"}, {"value": "20", "label": "Home 20 Mbps"}, {"value": "30", "label": "Home 30 Mbps"}, {"value": "50", "label": "Bisnis 50 Mbps"}, {"value": "100", "label": "Bisnis 100 Mbps"}]},
              {"key": "nunggak", "label": "Menunggak", "type": "toggle"},
              {"key": "dari", "label": "Terdaftar sejak", "type": "date"}
            ]
          },
          "form": {"fields": [{"key": "nama", "label": "Nama", "type": "text"}]},
          "actions": [
            {"key": "export", "label": "Unduh Excel", "scope": "global", "download": true, "icon": "fa-download"},
            {"key": "sync", "label": "Sinkron Mikrotik", "scope": "global", "confirm": "Sinkronkan semua secret PPPoE ke router sekarang?"},
            {"key": "broadcast", "label": "Kirim WA massal", "scope": "global", "fields": [
              {"key": "pesan", "label": "Pesan", "type": "textarea", "required": true, "placeholder": "Tulis pesan untuk pelanggan…"},
              {"key": "hanya_nunggak", "label": "Hanya pelanggan menunggak", "type": "toggle", "help": "Kirim ke pelanggan dengan tagihan belum dibayar."}
            ]},
            {"key": "aktifkan", "label": "Aktifkan layanan", "scope": "row", "tone": "success"},
            {"key": "isolir", "label": "Isolir", "scope": "row", "tone": "danger", "confirm": true},
            {"key": "suspend", "label": "Cuti layanan", "scope": "row", "tone": "warning", "fields": [
              {"key": "sampai", "label": "Sampai tanggal", "type": "date", "required": true},
              {"key": "alasan", "label": "Alasan", "type": "select", "options": [{"value": "pindah", "label": "Pindah rumah"}, {"value": "renov", "label": "Renovasi"}, {"value": "lain", "label": "Lainnya"}]}
            ]},
            {"key": "invoice", "label": "Unduh invoice", "scope": "row", "download": true}
          ]
        }
        """,
    )
}

private val SampleList: ModulePage by lazy {
    AppJson.decodeFromString(
        ModulePage.serializer(),
        """
        {
          "data": [
            {"id": 1024, "title": "Budi Santoso", "subtitle": "PPP-1024 · Home 20 Mbps · Jl. Melati 12", "badge": {"label": "Aktif", "tone": "success"}, "meta": "Rp 185.000"},
            {"id": 1025, "title": "Siti Rahmawati", "subtitle": "PPP-1025 · Home 10 Mbps", "badge": {"label": "Isolir", "tone": "danger"}, "meta": "2 bln"},
            {"id": 1026, "title": "CV Maju Jaya", "subtitle": "Bisnis 50 Mbps · ODP-07/3", "badge": {"label": "Menunggu", "tone": "warning"}},
            {"id": 1027, "title": "Ahmad Fauzi", "subtitle": "PPP-1027 · Home 30 Mbps", "avatar": "/storage/foto/1027.jpg", "meta": "12 Nov"},
            {"id": 1028, "title": "Dewi Lestari", "subtitle": "PPP-1028 · Home 20 Mbps", "badge": {"label": "Cuti", "tone": "info"}},
            {"id": 1029, "title": "", "subtitle": "Tanpa nama (judul kosong → #id)"},
            {"id": "a-77", "title": "Toko Berkah", "subtitle": "Bisnis 100 Mbps · tagihan gabungan", "badge": {"label": "Berhenti", "tone": "neutral"}, "meta": "Rp 1.250.000"}
          ],
          "meta": {"page": 1, "per_page": 20, "total": 248, "last_page": 13},
          "summary": [
            {"label": "Pelanggan aktif", "value": 231, "tone": "success"},
            {"label": "Isolir", "value": 12, "tone": "danger"},
            {"label": "Tagihan bulan ini", "value": 41250000, "display": "Rp 41,2 jt"},
            {"label": "Calon", "value": 5}
          ]
        }
        """,
    )
}

private val SampleDetail: ModuleDetail by lazy {
    AppJson.decodeFromString(
        ModuleDetail.serializer(),
        """
        {
          "id": 1024, "title": "Budi Santoso", "subtitle": "PPP-1024 · terdaftar 3 Feb 2024", "badge": {"label": "Aktif", "tone": "success"},
          "fields": [
            {"key": "telepon", "label": "Telepon", "type": "phone", "value": "081234567890"},
            {"key": "email", "label": "Email", "type": "email", "value": "budi@example.com"},
            {"key": "web", "label": "Situs", "type": "url", "value": "https://example.com"},
            {"key": "alamat", "label": "Alamat", "type": "textarea", "value": "Jl. Melati No. 12, RT 02/RW 05, Kel. Sukamaju"},
            {"key": "lokasi", "label": "Titik lokasi", "type": "location", "value": "-6.9147,107.6098"},
            {"key": "paket", "label": "Paket", "type": "select", "value": "20", "options": [{"value": "20", "label": "Home 20 Mbps"}]},
            {"key": "tarif", "label": "Tarif bulanan", "type": "money", "value": 185000},
            {"key": "mulai", "label": "Mulai berlangganan", "type": "date", "value": "2024-02-03"},
            {"key": "terakhir", "label": "Terakhir online", "type": "datetime", "value": "2026-11-14 08:21:00"},
            {"key": "autoisolir", "label": "Auto isolir", "type": "toggle", "value": true},
            {"key": "warna", "label": "Warna label peta", "type": "color", "value": "#16A34A"},
            {"key": "secret", "label": "Password PPPoE", "type": "password", "value": "rahasia"},
            {"key": "foto_rumah", "label": "Foto rumah", "type": "image", "value": [{"url": "/storage/rumah/1.jpg", "value": "rumah/1.jpg"}, {"url": "/storage/rumah/2.jpg", "value": "rumah/2.jpg"}]},
            {"key": "ktp", "label": "Scan KTP", "type": "file", "value": "/storage/ktp/1024.pdf"},
            {"key": "dokumen", "label": "Dokumen", "type": "file", "value": [{"url": "/storage/doc/kontrak.pdf", "value": "doc/kontrak.pdf", "name": "kontrak.pdf"}, {"url": "/storage/doc/bast.pdf", "value": "doc/bast.pdf", "name": "BAST instalasi.pdf"}]},
            {"key": "meta", "label": "Atribut radius", "type": "json", "value": "{\"rate-limit\": \"20M/20M\", \"pool\": \"pool-home\"}"},
            {"key": "catatan", "label": "Catatan", "type": "text", "value": null}
          ],
          "sections": [
            {"title": "Kontak", "fields": ["telepon", "email", "web", "alamat", "lokasi"]},
            {"title": "Layanan", "fields": ["paket", "tarif", "mulai", "terakhir", "autoisolir", "secret", "meta"]},
            {"title": "Berkas", "fields": ["foto_rumah", "ktp", "dokumen"]}
          ],
          "actions": ["aktifkan", "isolir", "suspend", "invoice"]
        }
        """,
    )
}

/** Semua tipe field form (value = mode ubah; mode tambah memakai default). */
private val SampleFormFields: List<ModuleField> by lazy {
    AppJson.decodeFromString(
        kotlinx.serialization.builtins.ListSerializer(ModuleField.serializer()),
        """
        [
          {"key": "kode", "label": "Kode pelanggan", "type": "text", "readonly": true, "value": "PPP-1024"},
          {"key": "nama", "label": "Nama lengkap", "type": "text", "required": true, "placeholder": "Sesuai KTP", "value": "Budi Santoso"},
          {"key": "email", "label": "Email", "type": "email", "value": "budi@example.com"},
          {"key": "telepon", "label": "No. WhatsApp", "type": "phone", "required": true, "value": "081234567890"},
          {"key": "web", "label": "Situs", "type": "url"},
          {"key": "alamat", "label": "Alamat", "type": "textarea", "required": true, "help": "Tulis patokan rumah bila perlu.", "value": "Jl. Melati No. 12"},
          {"key": "kuota", "label": "Kuota (GB)", "type": "number", "min": 0, "max": 1000, "value": 250},
          {"key": "tarif", "label": "Tarif bulanan", "type": "money", "required": true, "value": 185000, "default": 150000},
          {"key": "password", "label": "Password PPPoE", "type": "password", "help": "Kosongkan bila tidak diubah."},
          {"key": "mulai", "label": "Tanggal mulai", "type": "date", "required": true, "value": "2024-02-03"},
          {"key": "jadwal", "label": "Jadwal pemasangan", "type": "datetime", "value": "2026-11-20 09:00"},
          {"key": "jam", "label": "Jam tagih", "type": "time", "value": "08:00"},
          {"key": "status", "label": "Status", "type": "select", "required": true, "value": "aktif", "options": [{"value": "aktif", "label": "Aktif"}, {"value": "isolir", "label": "Isolir"}, {"value": "berhenti", "label": "Berhenti"}]},
          {"key": "paket_id", "label": "Paket", "type": "select", "required": true, "value": "20", "options": [
            {"value": "5", "label": "Lite 5 Mbps"}, {"value": "10", "label": "Home 10 Mbps"}, {"value": "15", "label": "Home 15 Mbps"},
            {"value": "20", "label": "Home 20 Mbps"}, {"value": "30", "label": "Home 30 Mbps"}, {"value": "40", "label": "Home 40 Mbps"},
            {"value": "50", "label": "Bisnis 50 Mbps"}, {"value": "75", "label": "Bisnis 75 Mbps"}, {"value": "100", "label": "Bisnis 100 Mbps"},
            {"value": "200", "label": "Dedicated 200 Mbps"}
          ]},
          {"key": "odp_id", "label": "ODP", "type": "select", "remote": true, "value": "77", "display": "ODP-07/3 · Sukamaju"},
          {"key": "layanan", "label": "Layanan tambahan", "type": "multiselect", "value": ["tv", "cctv"], "options": [
            {"value": "tv", "label": "IPTV"}, {"value": "cctv", "label": "CCTV cloud"}, {"value": "ip", "label": "IP publik"}, {"value": "voip", "label": "VoIP"}
          ]},
          {"key": "teknisi", "label": "Teknisi", "type": "select", "multiple": true, "value": ["a"], "options": [{"value": "a", "label": "Andi"}, {"value": "b", "label": "Bayu"}]},
          {"key": "autoisolir", "label": "Isolir otomatis", "type": "toggle", "help": "Putus layanan bila menunggak > 7 hari.", "value": true},
          {"key": "pajak", "label": "Kena PPN", "type": "toggle", "value": false},
          {"key": "npwp", "label": "NPWP", "type": "text", "show_if": {"field": "pajak", "op": "=", "value": "1"}},
          {"key": "foto", "label": "Foto rumah", "type": "image", "value": "/storage/rumah/1.jpg"},
          {"key": "ktp", "label": "Scan KTP", "type": "file", "required": true},
          {"key": "galeri", "label": "Foto instalasi", "type": "image", "multiple": true, "removable": true, "max": 6, "value": [{"url": "/storage/ins/1.jpg", "value": "ins/1.jpg"}, {"url": "/storage/ins/2.jpg", "value": "ins/2.jpg"}]},
          {"key": "lampiran", "label": "Lampiran", "type": "file", "multiple": true, "value": [{"url": "/storage/doc/kontrak.pdf", "value": "doc/kontrak.pdf", "name": "kontrak.pdf"}]},
          {"key": "lokasi", "label": "Titik lokasi", "type": "location", "value": "-6.9147,107.6098"},
          {"key": "warna", "label": "Warna label peta", "type": "color", "value": "#2563EB"},
          {"key": "atribut", "label": "Atribut radius (JSON)", "type": "json", "value": {"rate-limit": "20M/20M"}},
          {"key": "items", "label": "Item tagihan", "type": "repeater", "required": true, "min": 1, "max": 5, "value": [{"nama": "Biaya pasang", "qty": 1, "harga": 250000}], "fields": [
            {"key": "nama", "label": "Nama item", "type": "text", "required": true},
            {"key": "qty", "label": "Jumlah", "type": "number", "required": true, "min": 1},
            {"key": "harga", "label": "Harga", "type": "money", "required": true}
          ]}
        ]
        """,
    )
}

private const val QrPng = "data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAABUAAAAVCAAAAACMfPpKAAAAa0lEQVR4nFVQiQ0AMQhi/6W5B0Q0aZuiggI4CBIb/OIFoev/fR8ByfYh9Rx0aXwEpIWlymGpEVgdltRr6iM1PUNEw0xWtUgm7SUeJqDLNcQZuN3Ybawd77I5dvd4FoVTO0WTI5cUdmFMQmUeDInEPDz7EFQAAAAASUVORK5CYII="

/** Dashboard: stats, chart bar+line, tabel, list, kv, progress, teks (netral & bernada), aksi. */
private val SampleDashboard: PageData by lazy {
    AppJson.decodeFromString(
        PageData.serializer(),
        """
        {
          "key": "dashboard", "title": "Dashboard Keuangan",
          "filters": [
            {"key": "bulan", "label": "Bulan", "type": "month", "value": "2026-11-01", "default": "2026-11-01"},
            {"key": "area", "label": "Area", "type": "select", "options": [{"value": "utara", "label": "Utara"}, {"value": "selatan", "label": "Selatan"}]},
            {"key": "lunas", "label": "Lunas saja", "type": "toggle"}
          ],
          "actions": [
            {"key": "export", "label": "Unduh laporan", "download": true},
            {"key": "reset", "label": "Hitung ulang", "tone": "danger", "confirm": "Hitung ulang semua tagihan bulan ini?"}
          ],
          "blocks": [
            {"type": "stats", "title": "Ringkasan", "items": [
              {"label": "Pendapatan", "value": 41250000, "display": "Rp 41,2 jt", "icon": "fa-money-bill", "tone": "success", "hint": "+8% dari Oktober"},
              {"label": "Tunggakan", "value": 6100000, "display": "Rp 6,1 jt", "icon": "fa-file-invoice", "tone": "danger", "link": {"module": "invoice", "f": {"status": "unpaid"}}},
              {"label": "Pelanggan aktif", "value": 231, "icon": "fa-users"},
              {"label": "Tiket terbuka", "value": 7, "icon": "fa-ticket", "tone": "warning", "hint": "2 lewat SLA"},
              {"label": "Router online", "value": "14/15", "icon": "fa-server", "tone": "info"}
            ]},
            {"type": "chart", "title": "Pendapatan 6 bulan", "chart": "bar", "money": true,
              "labels": ["Jun", "Jul", "Agu", "Sep", "Okt", "Nov"],
              "series": [{"name": "Tertagih", "data": [32100000, 33500000, 35800000, 36200000, 38100000, 41250000]}, {"name": "Tunggakan", "data": [4200000, 3900000, 5100000, 4800000, 5600000, 6100000], "tone": "danger"}]},
            {"type": "chart", "title": "Pelanggan baru", "chart": "line", "labels": ["Jun", "Jul", "Agu", "Sep", "Okt", "Nov"], "series": [{"name": "Baru", "data": [12, 18, 9, 22, 15, 19]}]},
            {"type": "table", "title": "Tagihan teratas", "columns": [{"key": "no", "label": "No. invoice"}, {"key": "nama", "label": "Pelanggan"}, {"key": "jumlah", "label": "Jumlah", "align": "end"}, {"key": "status", "label": "Status"}],
              "rows": [
                {"no": "INV-2611-0012", "nama": "CV Maju Jaya", "jumlah": "Rp 1.250.000", "status": "Belum bayar"},
                {"no": "INV-2611-0040", "nama": "Toko Berkah", "jumlah": "Rp 950.000", "status": "Lunas"},
                {"no": "INV-2611-0103", "nama": "Budi Santoso", "jumlah": "Rp 185.000", "status": "Lunas"}
              ]},
            {"type": "table", "title": "Tabel kosong", "columns": [{"key": "a", "label": "A"}], "rows": [], "empty": "Belum ada pembayaran hari ini."},
            {"type": "list", "title": "Aktivitas terbaru", "items": [
              {"title": "Pembayaran Budi Santoso", "subtitle": "Transfer BCA · 08:12", "icon": "fa-money-bill", "meta": "Rp 185.000", "link": {"module": "invoice", "id": "88"}},
              {"title": "Tiket #T-221 ditutup", "subtitle": "Andi · ganti konektor", "icon": "fa-ticket", "badge": {"label": "Selesai", "tone": "success"}},
              {"title": "Router Sukamaju", "subtitle": "CPU 92%", "icon": "fa-server", "badge": {"label": "Tinggi", "tone": "danger"}, "link": {"page": "monitor"}}
            ]},
            {"type": "kv", "title": "Kas", "items": [
              {"label": "Saldo awal", "display": "Rp 12.000.000"},
              {"label": "Masuk", "display": "Rp 41.250.000", "tone": "success"},
              {"label": "Keluar", "display": "Rp 18.400.000", "tone": "danger"},
              {"label": "Saldo akhir", "value": "Rp 34.850.000"}
            ]},
            {"type": "progress", "title": "Target penagihan", "items": [
              {"label": "Area Utara", "value": 64},
              {"label": "Area Selatan", "value": 81},
              {"label": "Bandwidth uplink", "value": 93, "display": "930/1000 Mbps"},
              {"label": "Tiket SLA", "value": 50, "tone": "success"}
            ]},
            {"type": "text", "title": "Catatan", "text": "Penagihan bulan November dimulai tanggal 1. Pelanggan menunggak lebih dari 7 hari diisolir otomatis."},
            {"type": "text", "text": "2 router belum tersinkron sejak kemarin.", "tone": "warning"},
            {"type": "actions", "title": "Tindakan", "items": ["export", "reset"]}
          ]
        }
        """,
    )
}

/** Monitor: peta (marker + garis), pie, donut, konsol, html, gambar (data-URL), list kosong. */
private val SampleMonitor: PageData by lazy {
    AppJson.decodeFromString(
        PageData.serializer(),
        """
        {
          "key": "monitor", "title": "Monitor Jaringan", "refresh": 10,
          "blocks": [
            {"type": "map", "title": "Sebaran ODP", "height": 260, "markers": [
              {"lat": -6.9147, "lng": 107.6098, "title": "ODP-07/3", "subtitle": "6/8 port terpakai", "tone": "success", "link": {"module": "odp", "id": "7"}},
              {"lat": -6.9170, "lng": 107.6150, "title": "ODP-08/1", "subtitle": "8/8 penuh", "tone": "danger"},
              {"lat": -6.9110, "lng": 107.6040, "title": "OLT Sukamaju", "tone": "info"}
            ], "lines": [{"points": [[-6.9110, 107.6040], [-6.9147, 107.6098], [-6.9170, 107.6150]], "tone": "info", "label": "Feeder 1"}]},
            {"type": "chart", "title": "Status pelanggan", "chart": "pie", "labels": ["Aktif", "Isolir", "Cuti"], "series": [{"name": "Pelanggan", "data": [231, 12, 5]}]},
            {"type": "chart", "title": "Metode bayar", "chart": "donut", "money": true, "labels": ["Transfer", "Tunai", "QRIS", "Minimarket"], "series": [{"name": "Nilai", "data": [21000000, 8000000, 9500000, 2750000]}]},
            {"type": "chart", "title": "Grafik kosong", "chart": "bar", "labels": [], "series": []},
            {"type": "console", "title": "Log Mikrotik", "height": 200, "lines": [
              "08:20:01 ppp,info PPP-1024 logged in, 10.10.1.24",
              "08:20:07 ppp,info PPP-1025 disconnected: isolir",
              "08:20:15 system,error login failure for user admin from 182.1.2.3 via winbox",
              "08:21:00 dhcp,info lease 192.168.88.21 assigned to 3C:22:FB:01:9A:10"
            ]},
            {"type": "html", "title": "Pratinjau invoice", "height": 180, "html": "<html><body style='font-family:sans-serif;padding:12px'><h3>INV-2611-0103</h3><p>Budi Santoso<br>Home 20 Mbps — <b>Rp 185.000</b></p></body></html>"},
            {"type": "image", "title": "QR WhatsApp gateway", "height": 160, "url": "$QrPng"},
            {"type": "list", "title": "Perangkat offline", "items": [], "empty": "Semua perangkat online."}
          ]
        }
        """,
    )
}

// ── @Preview Android Studio ──────────────────────────────────────────────────

@Preview(showSystemUi = true, name = "engine-list-content")
@Composable
private fun PreviewList() = StaffTheme { Host { ListPreview(listState()) } }

@Preview(showSystemUi = true, name = "engine-detail-content")
@Composable
private fun PreviewDetail() = StaffTheme { Host { DetailPreview() } }

@Preview(showSystemUi = true, name = "engine-form-edit")
@Composable
private fun PreviewForm() = StaffTheme { Host { FormPreview(formState(creating = false)) } }

@Preview(showSystemUi = true, name = "engine-page-dashboard")
@Composable
private fun PreviewPage() = StaffTheme { Host { PagePreview(pageState(SampleDashboard)) } }

