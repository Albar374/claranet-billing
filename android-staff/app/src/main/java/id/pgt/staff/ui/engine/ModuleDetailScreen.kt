package id.pgt.staff.ui.engine

import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.rememberTgEnterState
import id.pgt.staff.ui.ds.motion.parallax
import android.widget.Toast
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AttachFile
import androidx.compose.material.icons.outlined.Call
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material.icons.outlined.Download
import androidx.compose.material.icons.outlined.Edit
import androidx.compose.material.icons.outlined.Email
import androidx.compose.material.icons.outlined.Map
import androidx.compose.material.icons.outlined.OpenInNew
import androidx.compose.material3.Icon
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import coil.compose.AsyncImage
import id.pgt.staff.data.AppJson
import id.pgt.staff.data.ModuleAction
import id.pgt.staff.data.ModuleDetail
import id.pgt.staff.data.ModuleField
import id.pgt.staff.data.ModuleFormException
import id.pgt.staff.data.ModuleSchema
import id.pgt.staff.data.asText
import id.pgt.staff.data.modules
import id.pgt.staff.data.storedFiles
import id.pgt.staff.deps
import id.pgt.staff.ui.components.BackTopBar
import id.pgt.staff.ui.components.Banner
import id.pgt.staff.ui.components.RefreshOnResume
import id.pgt.staff.ui.components.ResourceContent
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.components.tint
import id.pgt.staff.ui.ds.TgAlertDialog
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgSectionHeader
import id.pgt.staff.ui.ds.TgShapes
import id.pgt.staff.ui.ds.TgSheet
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastHost
import id.pgt.staff.ui.ds.TgToastState
import id.pgt.staff.ui.ds.TgYGroup
import id.pgt.staff.ui.ds.rememberTgToastState
import kotlinx.coroutines.launch
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.contentOrNull

internal data class DetailData(val schema: ModuleSchema, val detail: ModuleDetail) {
    val can get() = detail.can ?: schema.can

    /** Aksi yang diizinkan server untuk baris ini (key → definisi dari schema, atau objek lengkap). */
    val actions: List<ModuleAction> get() = detail.actionItems?.filter { it.key.isNotBlank() && !it.isGlobal }?.takeIf { it.isNotEmpty() } ?: detail.actions.mapNotNull { a ->
        when (a) {
            is JsonPrimitive -> a.contentOrNull?.let { k -> schema.actions.firstOrNull { it.key == k } }
            is JsonObject -> runCatching { AppJson.decodeFromJsonElement(ModuleAction.serializer(), a) }.getOrNull()
                ?.let { o -> schema.actions.firstOrNull { it.key == o.key }?.let { s -> if (o.label.isBlank()) s else o } ?: o }
            else -> null
        }
    }

    /** Field dikelompokkan per section; tanpa section → satu kartu. */
    val groups: List<Pair<String?, List<ModuleField>>> get() {
        val fields = detail.fields.filter { !it.hidden }
        val sections = detail.sections
        if (sections.isEmpty()) return listOf(null to fields)
        val used = mutableSetOf<String>()
        val out = sections.map { s ->
            s.title to s.fields.mapNotNull { e ->
                when (e) {
                    is JsonPrimitive -> fields.firstOrNull { it.key == e.content }
                    is JsonObject -> runCatching { AppJson.decodeFromJsonElement(ModuleField.serializer(), e) }.getOrNull()
                    else -> null
                }?.also { used += it.key }
            }
        }.filter { it.second.isNotEmpty() }
        val rest = fields.filter { it.key !in used }
        return if (rest.isEmpty()) out else out + (null to rest)
    }
}

@Composable
fun ModuleDetailScreen(module: String, id: String, onBack: () -> Unit, onEdit: () -> Unit, onDeleted: () -> Unit, filters: Map<String, String> = emptyMap()) {
    val d = deps()
    val api = d.api.modules
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val toast = rememberTgToastState()
    val vm = rememberResource("module-detail-$module-$id-${filters.hashCode()}") { DetailData(api.schema(module), if (filters.isEmpty()) api.detail(module, id) else api.detail(module, id, filters)) }
    RefreshOnResume(vm)
    val state by vm.state.collectAsStateWithLifecycle()
    val data = (state as? UiState.Content)?.data
    LaunchedEffect(vm) { vm.errors.collect { toast.show(it, tone = TgTint.Red) } }

    var confirmDelete by remember { mutableStateOf(false) }
    var deleting by remember { mutableStateOf(false) }
    var confirmAction by remember { mutableStateOf<ModuleAction?>(null) }
    var formAction by remember { mutableStateOf<ModuleAction?>(null) }
    var running by remember { mutableStateOf<String?>(null) }
    var image by remember { mutableStateOf<String?>(null) }

    /** Jalankan aksi; [onError] diisi bila aksi berasal dari sheet form (error tampil di sheet, bukan toast). */
    fun runAction(a: ModuleAction, values: FieldValues? = null, onError: ((String) -> Unit)? = null) {
        running = a.key
        scope.launch {
            try {
                if (a.download) {
                    val saved = Downloads.runAction(context, d.api, module, id, a, values)
                    formAction = null
                    Downloads.announce(scope, toast, context, saved)
                    return@launch
                }
                val payload = values?.payload(context, a.fields, editing = false)
                val res = api.action(module, id, a.key, payload, a.fields)
                formAction = null
                vm.load()
                toast.show(res.message?.ifBlank { null } ?: "${a.label} berhasil.", tone = TgTint.Green)
            } catch (e: kotlinx.coroutines.CancellationException) {
                throw e
            } catch (e: Exception) {
                val msg = e.message ?: "${a.label} gagal."
                if (e is ModuleFormException && values != null) values.applyErrors(e.errors)
                if (onError != null) onError(msg) else toast.show(msg, tone = TgTint.Red)
            } finally { running = null }
        }
    }

    /** Lampiran diunduh native (token API untuk server sendiri) lalu dibuka — bukan browser. */
    fun downloadFile(url: String, name: String) {
        scope.launch {
            toast.show("Mengunduh $name…", tone = TgTint.Blue, durationMs = 2500)
        }
        scope.launch {
            try {
                Downloads.announce(scope, toast, context, Downloads.fromUrl(context, d.api, url, name.ifBlank { "lampiran" }))
            } catch (e: kotlinx.coroutines.CancellationException) {
                throw e
            } catch (e: Exception) {
                toast.show(e.message ?: "Gagal mengunduh lampiran.", tone = TgTint.Red)
            }
        }
    }

    ModuleDetailFrame(data, deleting, toast, onBack, onEdit, onDelete = { confirmDelete = true }) { m ->
        ResourceContent(vm, m) { dd ->
            ModuleDetailBody(
                dd, id, running,
                onAction = { a ->
                    when {
                        a.fields.isNotEmpty() -> formAction = a
                        a.confirmText != null -> confirmAction = a
                        else -> runAction(a)
                    }
                },
                onImage = { image = it }, onFile = ::downloadFile,
            )
        }
    }

    confirmAction?.let { a ->
        EngineConfirmDialog(a, onConfirm = { confirmAction = null; runAction(a) }, onDismiss = { confirmAction = null })
    }

    formAction?.let { a -> ActionFormSheet(module, a, running == a.key, onDismiss = { if (running == null) formAction = null }) { values, onErr -> runAction(a, values, onErr) } }

    if (confirmDelete) DeleteConfirmDialog(
        data?.detail?.title,
        onConfirm = {
            confirmDelete = false; deleting = true
            scope.launch {
                try {
                    val res = api.delete(module, id)
                    Toast.makeText(context, res.message?.ifBlank { null } ?: "Data dihapus.", Toast.LENGTH_SHORT).show()
                    onDeleted()
                } catch (e: Exception) {
                    toast.show(e.message ?: "Gagal menghapus.", tone = TgTint.Red)
                } finally { deleting = false }
            }
        },
        onDismiss = { confirmDelete = false },
    )

    image?.let { url -> ImageViewer(url) { image = null } }
}

/** Kerangka layar detail: top bar (ubah/hapus sesuai hak akses) + host toast; isi lewat [content]. */
@Composable
internal fun ModuleDetailFrame(
    data: DetailData?,
    deleting: Boolean,
    toast: TgToastState,
    onBack: () -> Unit,
    onEdit: () -> Unit,
    onDelete: () -> Unit,
    content: @Composable (Modifier) -> Unit,
) {
    val c = TgTheme.colors
    Box(Modifier.fillMaxSize().background(c.page)) {
        Scaffold(
            containerColor = c.page,
            topBar = {
                BackTopBar(data?.schema?.title?.ifBlank { null } ?: "Detail", onBack) {
                    if (data != null && data.can.edit && data.schema.form != null) TgIconButton(Icons.Outlined.Edit, "Ubah", onEdit)
                    if (data != null && data.can.delete) TgIconButton(Icons.Outlined.Delete, "Hapus", onDelete, theme = TgTint.Red, enabled = !deleting)
                }
            },
        ) { pad -> content(Modifier.padding(pad)) }
        TgToastHost(toast)
    }
}

/**
 * Isi detail: hero (pita gradien nada + avatar bergradien + judul/badge, parallax saat digulir), seksi YGroup per
 * section, grup tombol aksi baris.
 */
@Composable
internal fun ModuleDetailBody(
    dd: DetailData,
    id: String,
    running: String?,
    onAction: (ModuleAction) -> Unit,
    onImage: (String) -> Unit,
    onFile: (url: String, name: String) -> Unit,
) {
    val c = TgTheme.colors
    val scroll = rememberScrollState()
    val det = dd.detail
    val title = det.title.ifBlank { "#${det.idText.ifBlank { id }}" }
    val tint = det.badge?.tone?.let(::toneOf)?.takeIf { it != Tone.Neutral }?.tint() ?: hashTint(dd.schema.title.ifBlank { title })
    val band = c.tint(tint).c(3)
    Column(Modifier.fillMaxSize().verticalScroll(scroll)) {
        // Hero: bergerak 0,4× kecepatan gulir dan memudar (dibaca di layer grafis → tanpa recomposition).
        Box(
            Modifier.fillMaxWidth().parallax(scroll, 0.4f, fade = true).background(Brush.verticalGradient(listOf(band, c.page))),
        ) {
            Column(Modifier.fillMaxWidth().padding(start = TgSpace.screenEdge, end = TgSpace.screenEdge, top = TgSpace.s4, bottom = TgSpace.s3_5)) {
                val letters = det.title.any { it.isLetter() }
                GradientAvatar(
                    if (letters) det.title else null, tint, size = 64.dp,
                    icon = if (letters) null else moduleIcon(dd.schema.icon),
                    shape = TgShapes.r6, modifier = Modifier.enter3d(0, degrees = 12f),
                )
                Spacer(Modifier.height(TgSpace.s3))
                Text(title, style = TgTheme.type.h4, color = c.color, modifier = Modifier.enter3d(1).semantics { heading() })
                det.subtitle?.takeIf { it.isNotBlank() }?.let {
                    Spacer(Modifier.height(TgSpace.s1))
                    Text(it, style = TgTheme.type.body(4), color = c.colorMuted)
                }
                det.badge?.takeIf { it.label.isNotBlank() }?.let {
                    Spacer(Modifier.height(TgSpace.s2_5))
                    ToneBadge(it.label, it.tone, Modifier.enter3d(2))
                }
            }
        }

        Column(
            Modifier.fillMaxWidth().padding(start = TgSpace.screenEdge, end = TgSpace.screenEdge, bottom = TgSpace.s3),
            verticalArrangement = Arrangement.spacedBy(TgSpace.s3_5),
        ) {
            dd.groups.forEach { (title, fields) ->
                Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                    if (title != null) TgSectionHeader(title, uppercase = true, modifier = Modifier.padding(top = TgSpace.s1))
                    TgYGroup {
                        fields.forEach { f -> item { DetailRow(f, onImage = onImage, onFile = onFile) } }
                    }
                }
            }

            val actions = dd.actions
            if (actions.isNotEmpty()) Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                TgSectionHeader("Aksi", uppercase = true, modifier = Modifier.padding(top = TgSpace.s1))
                actions.forEachIndexed { i, a ->
                    val busy = running == a.key
                    val tone = toneOf(a.tone)
                    // Aksi utama (pertama & bernada) solid; sisanya outlined → satu titik fokus.
                    TgButton(
                        a.label.ifBlank { a.key }, { onAction(a) }, Modifier.fillMaxWidth(),
                        theme = if (tone == Tone.Neutral) TgTint.Neutral else tone.tint(),
                        solid = i == 0 && tone != Tone.Neutral,
                        variant = if (i == 0 && tone != Tone.Neutral) TgButtonVariant.Default else TgButtonVariant.Outlined,
                        size = TgControlSize.S5,
                        iconLeft = actionIcon(a), enabled = running == null, loading = busy,
                    )
                }
            }
            Spacer(Modifier.height(TgSpace.s3))
        }
    }
}

/** Konfirmasi hapus data detail. */
@Composable
internal fun DeleteConfirmDialog(title: String?, onConfirm: () -> Unit, onDismiss: () -> Unit) {
    TgAlertDialog(
        title = "Hapus data ini?",
        onDismiss = onDismiss,
        confirmText = "Hapus",
        onConfirm = onConfirm,
        description = "${title?.ifBlank { null } ?: "Data"} akan dihapus dan tidak bisa dikembalikan.",
        destructive = true,
        icon = Icons.Outlined.Delete,
    )
}

/** Baris label/nilai dalam grup + aksi sesuai tipe: telepon, email, URL, peta, gambar, lampiran. */
@Composable
private fun DetailRow(f: ModuleField, onImage: (String) -> Unit, onFile: (url: String, name: String) -> Unit) {
    val context = LocalContext.current
    val serverUrl = engineServerUrl()
    val c = TgTheme.colors
    val accent = c.tint(TgTint.Blue).c(11)
    val text = displayOf(f)
    val raw = f.value.asText()
    val loc = if (f.type == "location") locationOf(f.value) else null
    val tap: Triple<ImageVector, String, () -> Unit>? = when {
        raw.isBlank() && loc == null -> null
        f.type == "phone" -> Triple(Icons.Outlined.Call, "Telepon", { dial(context, raw); Unit })
        f.type == "email" -> Triple(Icons.Outlined.Email, "Kirim email", { mail(context, raw); Unit })
        f.type == "url" -> Triple(Icons.Outlined.OpenInNew, "Buka tautan", { openExternal(context, raw); Unit })
        f.type == "file" && f.value is JsonArray -> null
        f.type == "file" -> Triple(Icons.Outlined.AttachFile, "Unduh lampiran", { onFile(absoluteUrl(serverUrl, raw), raw.substringAfterLast('/').substringBefore('?')); Unit })
        loc != null -> Triple(Icons.Outlined.Map, "Buka peta", { openMap(context, loc.first, loc.second); Unit })
        else -> null
    }
    Row(
        Modifier.fillMaxWidth().heightIn(min = 56.dp)
            .let { m -> tap?.let { m.clickable(onClickLabel = it.second, onClick = it.third) } ?: m }
            .padding(horizontal = TgSpace.s3_5, vertical = TgSpace.s2_5),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Column(Modifier.weight(1f)) {
            Text(f.label, style = TgTheme.type.body(2), color = c.colorMuted)
            Spacer(Modifier.height(TgSpace.s0_5))
            when {
                f.type == "image" && raw.isNotBlank() -> {
                    // Nilai: URL teks, daftar URL, atau daftar {url, value, name} (field `multiple`).
                    val urls = (f.value as? JsonArray)?.let { arr -> arr.storedFiles().map { it.url } } ?: listOf(raw)
                    Row(Modifier.horizontalScroll(rememberScrollState()).padding(top = TgSpace.s1_5), horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                        urls.forEachIndexed { i, u ->
                            val abs = absoluteUrl(serverUrl, u)
                            AsyncImage(
                                model = abs, contentDescription = "${f.label} ${i + 1}", contentScale = ContentScale.Crop,
                                modifier = Modifier.size(88.dp).clip(TgShapes.r4).background(c.color(3))
                                    .border(1.dp, c.borderColor, TgShapes.r4)
                                    .clickable(onClickLabel = "Lihat foto") { onImage(abs) },
                            )
                        }
                    }
                }
                f.type == "file" && f.value is JsonArray -> Column {
                    val list = f.value.storedFiles()
                    if (list.isEmpty()) Text(text, style = TgTheme.type.body(4), color = c.color)
                    list.forEach { sf ->
                        val name = sf.name ?: sf.url.substringAfterLast('/').substringBefore('?')
                        Row(
                            Modifier.fillMaxWidth().heightIn(min = 48.dp).clip(TgShapes.r2)
                                .clickable(onClickLabel = "Unduh $name") { onFile(absoluteUrl(serverUrl, sf.url), name) },
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Icon(Icons.Outlined.AttachFile, contentDescription = null, tint = accent, modifier = Modifier.size(18.dp))
                            Spacer(Modifier.width(TgSpace.s2))
                            Text(name, style = TgTheme.type.body(4), color = accent, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                            Icon(Icons.Outlined.Download, contentDescription = null, tint = c.colorMuted, modifier = Modifier.size(18.dp))
                        }
                    }
                }
                f.type == "color" && raw.isNotBlank() -> Row(verticalAlignment = Alignment.CenterVertically) {
                    val col = runCatching { Color(android.graphics.Color.parseColor(raw.trim())) }.getOrNull()
                    if (col != null) Box(Modifier.size(18.dp).clip(CircleShape).background(col).border(1.dp, c.borderColor, CircleShape))
                    Spacer(Modifier.width(TgSpace.s2))
                    Text(text, style = TgTheme.type.body(4).merge(TgTheme.type.tabular), color = c.color)
                }
                f.type == "json" -> Text(
                    text, style = TgTheme.type.body(2).copy(fontFamily = FontFamily.Monospace), color = c.color,
                    modifier = Modifier.padding(top = TgSpace.s1_5).fillMaxWidth().clip(TgShapes.r3).background(c.color(3)).padding(TgSpace.s2_5),
                )
                else -> Text(text, style = TgTheme.type.body(4), color = if (tap != null) accent else c.color)
            }
        }
        tap?.let { Icon(it.first, contentDescription = null, tint = accent, modifier = Modifier.padding(start = TgSpace.s2).size(20.dp)) }
    }
}

/** Foto layar penuh; ketuk tutup untuk kembali. Latar hitam disengaja (penampil foto). */
@Composable
private fun ImageViewer(url: String, onDismiss: () -> Unit) {
    Dialog(onDismissRequest = onDismiss, properties = DialogProperties(usePlatformDefaultWidth = false)) {
        Box(Modifier.fillMaxSize().background(Color.Black)) {
            AsyncImage(model = url, contentDescription = "Foto", contentScale = ContentScale.Fit, modifier = Modifier.fillMaxSize())
            TgIconButton(
                Icons.Outlined.Close, "Tutup", onDismiss,
                modifier = Modifier.statusBarsPadding().padding(TgSpace.s2).align(Alignment.TopEnd),
                tint = Color.White,
            )
        }
    }
}

/** Aksi dengan input tambahan (mis. alasan) → sheet form. */
@Composable
internal fun ActionFormSheet(module: String, action: ModuleAction, running: Boolean, onDismiss: () -> Unit, onSubmit: (FieldValues, (String) -> Unit) -> Unit) {
    val values = remember(action.key) { FieldValues().apply { init(action.fields, creating = true) } }
    var error by remember { mutableStateOf<String?>(null) }
    TgSheet(onDismiss = onDismiss, title = action.label.ifBlank { action.key }) {
        Column(
            Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).navigationBarsPadding().imePadding(),
            verticalArrangement = Arrangement.spacedBy(TgSpace.s3),
        ) {
            action.confirmText?.let { Text(it, style = TgTheme.type.body(3), color = TgTheme.colors.colorMuted) }
            action.fields.filter { values.visible(it, action.fields) }.forEach { f -> FieldInput(f, values, module, enabled = !running) }
            error?.let { Banner(it, Tone.Danger) }
            val tone = toneOf(action.tone)
            TgButton(
                action.label.ifBlank { "Kirim" },
                {
                    error = null
                    if (values.validate(action.fields, editing = false)) onSubmit(values) { error = it }
                    else error = "Periksa kembali isian yang ditandai."
                },
                Modifier.fillMaxWidth(),
                theme = if (tone == Tone.Danger) TgTint.Red else TgTint.Blue, solid = true, size = TgControlSize.S5,
                iconLeft = actionIcon(action), loading = running,
            )
            Spacer(Modifier.height(TgSpace.s2))
        }
    }
}
