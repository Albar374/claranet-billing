package id.pgt.staff.ui.screens.teknisi

import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.parallax
import id.pgt.staff.ui.ds.motion.pressDepth
import androidx.compose.foundation.interaction.MutableInteractionSource
import android.content.Intent
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.AddAPhoto
import androidx.compose.material.icons.outlined.Call
import androidx.compose.material.icons.outlined.Chat
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.Map
import androidx.compose.material.icons.outlined.PhotoCamera
import androidx.compose.material.icons.outlined.PhotoLibrary
import androidx.compose.material.icons.outlined.Send
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import coil.compose.AsyncImage
import id.pgt.staff.data.TicketDetail
import id.pgt.staff.deps
import id.pgt.staff.ui.components.Files
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.StatusBadge
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.ds.TgAlertDialog
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSectionHeader
import id.pgt.staff.ui.ds.TgSheet
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgSpinner
import id.pgt.staff.ui.ds.TgTextArea
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastState
import id.pgt.staff.ui.ds.rememberTgToastState
import id.pgt.staff.ui.screens.hris.DetailRow
import id.pgt.staff.ui.screens.hris.HrisScaffold
import id.pgt.staff.ui.screens.hris.MutedText
import id.pgt.staff.ui.screens.hris.PriorityBadge
import id.pgt.staff.ui.screens.hris.HeroPanel
import id.pgt.staff.ui.screens.hris.HeroStat
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.screens.hris.StateContent
import kotlinx.coroutines.launch
import java.io.File

/** Slot foto lapangan sesuai kolom tiket di billing. */
private val PhotoSlots = listOf(
    "photo_progress_1" to "Progres",
    "photo_modem" to "Modem / ONT",
    "photo_odp" to "ODP",
    "photo_fo_power" to "Redaman FO",
    "photo_speedtest" to "Speedtest",
)

@Composable
fun TicketDetailScreen(id: Int, onBack: () -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val toast = rememberTgToastState()
    val vm = rememberResource("ticket-$id") { d.api.ticket(id) }
    val state by vm.state.collectAsStateWithLifecycle()
    val ticket = (state as? UiState.Content)?.data

    var progress by rememberSaveable { mutableStateOf("") }
    var sendingProgress by remember { mutableStateOf(false) }
    var slotFor by remember { mutableStateOf<String?>(null) }
    var uploading by remember { mutableStateOf<String?>(null) }
    var confirmClose by remember { mutableStateOf(false) }
    var closing by remember { mutableStateOf(false) }
    var pendingPhoto by rememberSaveable { mutableStateOf<Pair<String, String>?>(null) }

    fun upload(field: String, file: File) {
        uploading = field
        scope.launch {
            val r = runCatching { d.api.uploadTicketPhoto(id, field, file).message }
            uploading = null
            vm.load()
            toast.show(r.getOrElse { it.message ?: "Upload gagal." }, tone = if (r.isSuccess) TgTint.Green else TgTint.Red)
        }
    }

    val camera = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok ->
        val p = pendingPhoto
        pendingPhoto = null
        if (ok && p != null) scope.launch {
            val file = runCatching { Files.compressImage(context, Uri.fromFile(File(p.second))) }.getOrNull()
            if (file != null) upload(p.first, file) else toast.show("Foto gagal diproses.", tone = TgTint.Red)
        }
    }
    val gallery = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri ->
        val field = pendingPhoto?.first
        pendingPhoto = null
        if (uri != null && field != null) scope.launch {
            val file = runCatching { Files.compressImage(context, uri) }.getOrNull()
            if (file != null) upload(field, file) else toast.show("Foto gagal diproses.", tone = TgTint.Red)
        }
    }

    TicketDetailContent(
        state = state, onBack = onBack, onRetry = { vm.load() }, toast = toast,
        progress = progress, onProgress = { progress = it }, sendingProgress = sendingProgress,
        onSendProgress = {
            sendingProgress = true
            scope.launch {
                val r = runCatching { d.api.addProgress(id, progress.trim()) }
                sendingProgress = false
                if (r.isSuccess) { progress = ""; vm.load() } else toast.show(r.exceptionOrNull()?.message ?: "Gagal menyimpan progres.", tone = TgTint.Red)
            }
        },
        uploading = uploading, onSlot = { slotFor = it }, closing = closing, onClose = { confirmClose = true },
    )

    slotFor?.let { field ->
        PhotoSourceSheet(
            label = PhotoSlots.first { it.first == field }.second,
            onDismiss = { slotFor = null },
            onCamera = {
                val (file, uri) = Files.newPhoto(context)
                pendingPhoto = field to file.path
                slotFor = null
                camera.launch(uri)
            },
            onGallery = {
                pendingPhoto = field to ""
                slotFor = null
                gallery.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly))
            },
        )
    }

    if (confirmClose && ticket != null) CloseTicketDialog(ticket.number, onDismiss = { confirmClose = false }) {
        confirmClose = false; closing = true
        scope.launch {
            val r = runCatching { d.api.closeTicket(id).message }
            closing = false; vm.load()
            toast.show(r.getOrElse { it.message ?: "Gagal menutup tiket." }, tone = if (r.isSuccess) TgTint.Green else TgTint.Red)
        }
    }
}

/** Tampilan detail tiket tanpa akses API/kamera (dipakai layar asli & pratinjau). [onSlot] menerima nama kolom foto. */
@Composable
internal fun TicketDetailContent(
    state: UiState<TicketDetail>,
    onBack: () -> Unit,
    onRetry: () -> Unit,
    progress: String,
    onProgress: (String) -> Unit,
    sendingProgress: Boolean,
    onSendProgress: () -> Unit,
    uploading: String?,
    onSlot: (String) -> Unit,
    closing: Boolean,
    onClose: () -> Unit,
    toast: TgToastState? = null,
) {
    val context = LocalContext.current
    val ticket = (state as? UiState.Content)?.data
    val open = ticket != null && ticket.closedAt == null && ticket.status != "closed"
    HrisScaffold(
        ticket?.number ?: "Detail tiket", onBack, toast,
        subtitle = ticket?.let { ticketTypeLabel(it.type) },
        bottom = if (open) ({
            TgButton(
                "Tutup tiket", onClose, Modifier.fillMaxWidth(), theme = TgTint.Blue, solid = true, size = TgControlSize.S5,
                enabled = ticket!!.photos.isNotEmpty(), loading = closing, iconLeft = Icons.Outlined.CheckCircle,
            )
            if (ticket.photos.isEmpty()) MutedText("Unggah minimal 1 foto lapangan untuk menutup tiket.", Modifier.fillMaxWidth())
        }) else null,
    ) { mod ->
        StateContent(state, onRetry, mod) { t ->
            val c = TgTheme.colors
            val scroll = rememberScrollState()
            Column(
                Modifier.fillMaxSize().verticalScroll(scroll).padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
                verticalArrangement = Arrangement.spacedBy(TgSpace.s3),
            ) {
                // Hero ringkasan: panel berwarna jenis tiket (identitas, judul besar, status & prioritas, waktu).
                // Momen layar: hero bergeser lebih lambat dari scroll (parallax, mati saat reduce motion).
                HeroPanel(Modifier.parallax(scroll, 0.35f, fade = true), tint = ticketTint(t.type)) {
                    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
                        TgIconTile(ticketIcon(t.type), theme = ticketTint(t.type), size = TgControlSize.S4.height)
                        Text(
                            listOfNotNull(ticketTypeLabel(t.type), t.number).joinToString(" · "),
                            style = TgTheme.type.label(3), color = c.colorMuted, modifier = Modifier.weight(1f), maxLines = 1, overflow = TextOverflow.Ellipsis,
                        )
                    }
                    Spacer(Modifier.height(TgSpace.s3))
                    Text(t.title?.ifBlank { null } ?: t.complaintType ?: ticketTypeLabel(t.type), style = TgTheme.type.h4, color = c.color)
                    Spacer(Modifier.height(TgSpace.s2_5))
                    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                        StatusBadge(ticketStatusLabel(t.status), if (t.closedAt != null) "CLOSED" else t.status)
                        PriorityBadge(t.priority)
                    }
                    Spacer(Modifier.height(TgSpace.s3))
                    Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s4)) {
                        HeroStat("Dibuat", Fmt.dateTime(t.createdAt), Modifier.weight(1f), style = TgTheme.type.label(4))
                        t.closedAt?.let { HeroStat("Ditutup", Fmt.dateTime(it), Modifier.weight(1f), style = TgTheme.type.label(4)) }
                    }
                }

                val rows = buildList {
                    t.complaintType?.let { add("Jenis keluhan" to it) }
                    if (t.technicians.isNotEmpty()) add("Teknisi" to t.technicians.joinToString { it.name.orEmpty() })
                    if (t.repairTypes.isNotEmpty()) add("Jenis perbaikan" to t.repairTypes.joinToString { "${it.name} (${it.points ?: 0} poin)" })
                }
                if (!t.description.isNullOrBlank() || rows.isNotEmpty()) Column {
                    TgSectionHeader("Rincian")
                    Spacer(Modifier.height(TgSpace.s2))
                    TgCard {
                        if (!t.description.isNullOrBlank()) {
                            Text(t.description, style = TgTheme.type.body(4), color = c.color)
                            if (rows.isNotEmpty()) Spacer(Modifier.height(TgSpace.s2))
                        }
                        rows.forEachIndexed { i, (k, v) -> DetailRow(k, v, divider = i < rows.lastIndex) }
                    }
                }

                t.customer?.let { CustomerCard(t, context) }

                // Foto lapangan
                Column {
                    TgSectionHeader("Foto lapangan", subtitle = if (t.closedAt == null) "Ketuk slot untuk mengambil atau mengganti foto." else null)
                    Spacer(Modifier.height(TgSpace.s2))
                    TgCard {
                        PhotoSlots.chunked(3).forEachIndexed { ri, row ->
                            if (ri > 0) Spacer(Modifier.height(TgSpace.s2_5))
                            Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
                                row.forEach { (field, label) ->
                                    PhotoSlot(label, t.photos[field], uploading == field, t.closedAt == null, Modifier.weight(1f)) { onSlot(field) }
                                }
                                repeat(3 - row.size) { Spacer(Modifier.weight(1f)) }
                            }
                        }
                    }
                }

                // Progres
                Column {
                    TgSectionHeader("Progres")
                    Spacer(Modifier.height(TgSpace.s2))
                    TgCard {
                        if (t.progresses.isEmpty()) MutedText("Belum ada catatan progres.")
                        t.progresses.forEachIndexed { i, p ->
                            Box(Modifier.enter3d(i, key = "p$i", distance = 12.dp, degrees = 0f)) {
                                ProgressItem(p.message.orEmpty(), "${p.actorName ?: "-"} · ${Fmt.dateTime(p.createdAt)}", last = i == t.progresses.lastIndex)
                            }
                        }
                        if (t.closedAt == null) {
                            Spacer(Modifier.height(TgSpace.s3))
                            Row(verticalAlignment = Alignment.Bottom, horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
                                TgTextArea(
                                    progress, { if (it.length <= 1000) onProgress(it) }, Modifier.weight(1f),
                                    placeholder = "Tambah catatan progres…", minLines = 2, maxLines = 5, contentDescription = "Catatan progres",
                                )
                                if (sendingProgress) Box(Modifier.size(TgControlSize.S4.height), contentAlignment = Alignment.Center) { TgSpinner() }
                                else TgIconButton(
                                    Icons.Outlined.Send, contentDescription = "Kirim progres", onClick = onSendProgress,
                                    theme = TgTint.Blue, solid = true, variant = TgButtonVariant.Default, enabled = progress.isNotBlank(),
                                )
                            }
                        }
                    }
                }
                Spacer(Modifier.height(TgSpace.s2))
            }
        }
    }
}

/** Satu entri timeline progres: titik aksen + garis vertikal ke entri berikutnya. */
@Composable
private fun ProgressItem(message: String, meta: String, last: Boolean) {
    val c = TgTheme.colors
    val accent = c.tint(TgTint.Blue).c(9)
    Row(Modifier.fillMaxWidth().height(IntrinsicSize.Min)) {
        // Entri terakhir (terbaru) disorot: titik lebih besar bercincin aksen; yang lama titik kecil netral.
        Column(Modifier.width(20.dp).fillMaxHeight(), horizontalAlignment = Alignment.CenterHorizontally) {
            Spacer(Modifier.height(if (last) 3.dp else 6.dp))
            if (last) Box(Modifier.size(16.dp).background(c.tint(TgTint.Blue).c(4), CircleShape), contentAlignment = Alignment.Center) {
                Box(Modifier.size(8.dp).background(accent, CircleShape))
            } else Box(Modifier.size(10.dp).background(c.color(8), CircleShape))
            if (!last) Box(Modifier.width(2.dp).weight(1f).background(c.color(5)))
        }
        Column(Modifier.weight(1f).padding(start = TgSpace.s2_5, bottom = if (last) TgSpace.s0 else TgSpace.s3_5)) {
            Text(message, style = if (last) TgTheme.type.label(4) else TgTheme.type.body(4), color = c.color)
            Text(meta, style = TgTheme.type.body(2).merge(TgTheme.type.tabular), color = c.colorMuted, modifier = Modifier.padding(top = TgSpace.s0_5))
        }
    }
}

/** Sheet sumber foto (kamera / galeri) untuk satu slot foto lapangan. */
@Composable
internal fun PhotoSourceSheet(label: String, onDismiss: () -> Unit, onCamera: () -> Unit, onGallery: () -> Unit) {
    TgSheet(onDismiss = onDismiss, title = "Foto $label") {
        Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
            TgButton("Ambil foto", onCamera, Modifier.fillMaxWidth(), theme = TgTint.Blue, solid = true, size = TgControlSize.S5, iconLeft = Icons.Outlined.PhotoCamera)
            TgButton("Pilih dari galeri", onGallery, Modifier.fillMaxWidth(), variant = TgButtonVariant.Outlined, size = TgControlSize.S5, iconLeft = Icons.Outlined.PhotoLibrary)
        }
    }
}

@Composable
internal fun CloseTicketDialog(number: String?, onDismiss: () -> Unit, onConfirm: () -> Unit) = TgAlertDialog(
    title = "Tutup tiket ${number ?: ""}?",
    description = "Pastikan pekerjaan sudah selesai. Poin akan diberikan ke teknisi setelah tiket ditutup.",
    onDismiss = onDismiss,
    confirmText = "Tutup tiket",
    onConfirm = onConfirm,
    icon = Icons.Outlined.CheckCircle,
)

@Composable
private fun CustomerCard(t: TicketDetail, context: android.content.Context) {
    val c = t.customer ?: return
    Column {
        TgSectionHeader("Pelanggan")
        Spacer(Modifier.height(TgSpace.s2))
        TgCard {
            val rows = buildList {
                add("Nama" to (c.name ?: "-"))
                c.customerId?.let { add("ID pelanggan" to it) }
                c.`package`?.let { add("Paket" to it) }
                c.address?.let { add("Alamat" to it) }
            }
            rows.forEachIndexed { i, (k, v) -> DetailRow(k, v, divider = i < rows.lastIndex) }
            val phone = (c.phone ?: c.whatsapp)?.filter { it.isDigit() || it == '+' }
            val wa = (c.whatsapp ?: c.phone)?.filter(Char::isDigit)?.let { if (it.startsWith("0")) "62" + it.drop(1) else it }
            if (!phone.isNullOrBlank() || !wa.isNullOrBlank()) {
                Spacer(Modifier.height(TgSpace.s3))
                Row(horizontalArrangement = Arrangement.spacedBy(TgSpace.s2_5)) {
                    if (!phone.isNullOrBlank()) TgButton(
                        "Telepon", { context.startActivity(Intent(Intent.ACTION_DIAL, Uri.parse("tel:$phone"))) }, Modifier.weight(1f),
                        variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.Call,
                    )
                    if (!wa.isNullOrBlank()) TgButton(
                        "WhatsApp", { runCatching { context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse("https://wa.me/$wa"))) } }, Modifier.weight(1f),
                        theme = TgTint.Green, variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.Chat,
                    )
                }
            }
            if (!c.address.isNullOrBlank()) {
                Spacer(Modifier.height(TgSpace.s2_5))
                TgButton(
                    "Buka di peta", { runCatching { context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse("geo:0,0?q=" + Uri.encode(c.address)))) } },
                    Modifier.fillMaxWidth(), variant = TgButtonVariant.Outlined, iconLeft = Icons.Outlined.Map,
                )
            }
        }
    }
}

/** Slot foto 1:1: kosong = kotak bergaris + ikon kamera; terisi = gambar; overlay spinner saat unggah. */
@Composable
private fun PhotoSlot(label: String, url: String?, uploading: Boolean, editable: Boolean, modifier: Modifier, onClick: () -> Unit) {
    val c = TgTheme.colors
    val shape = RoundedCornerShape(TgRadius.r4)
    val src = remember { MutableInteractionSource() }
    Column(modifier, horizontalAlignment = Alignment.CenterHorizontally) {
        Box(
            // Step & press: slot turun + bayangan mengecil saat ditekan (reduce motion => statis).
            Modifier.fillMaxWidth().aspectRatio(1f).pressDepth(src, shape, restElevation = 2.dp, pressedElevation = 0.dp).clip(shape)
                .background(c.color(2)).border(1.dp, if (url != null) c.borderColor else c.color(7), shape)
                .clickable(interactionSource = src, indication = null, enabled = editable && !uploading, role = Role.Button, onClickLabel = if (url != null) "Ganti foto $label" else "Ambil foto $label", onClick = onClick)
                .semantics { contentDescription = "Foto $label: " + if (url != null) "sudah diunggah" else "belum ada" },
            contentAlignment = Alignment.Center,
        ) {
            if (url != null) AsyncImage(model = url, contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.fillMaxSize())
            else Icon(Icons.Outlined.AddAPhoto, contentDescription = null, tint = c.colorMuted, modifier = Modifier.size(24.dp))
            if (uploading) Box(Modifier.fillMaxSize().background(c.background.copy(alpha = 0.75f)), contentAlignment = Alignment.Center) { TgSpinner() }
        }
        Text(
            label, style = TgTheme.type.body(2), color = c.colorMuted, maxLines = 1, overflow = TextOverflow.Ellipsis,
            textAlign = TextAlign.Center, modifier = Modifier.padding(top = TgSpace.s1_5),
        )
    }
}
