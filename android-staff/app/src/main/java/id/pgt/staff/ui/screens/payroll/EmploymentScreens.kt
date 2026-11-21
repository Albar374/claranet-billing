package id.pgt.staff.ui.screens.payroll

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Badge
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.Download
import androidx.compose.material.icons.outlined.FolderOff
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import id.pgt.staff.data.Employment
import id.pgt.staff.data.EmploymentContract
import id.pgt.staff.data.EmploymentDocument
import id.pgt.staff.deps
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.RefreshOnResume
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastState
import id.pgt.staff.ui.ds.rememberTgToastState
import id.pgt.staff.ui.engine.Downloads
import id.pgt.staff.ui.screens.hris.CardTitle
import id.pgt.staff.ui.screens.hris.DetailRow
import id.pgt.staff.ui.screens.hris.HeroPanel
import id.pgt.staff.ui.screens.hris.HrisScaffold
import id.pgt.staff.ui.screens.hris.MutedText
import id.pgt.staff.ui.screens.hris.StateContent
import kotlinx.coroutines.launch

/** Data kepegawaian karyawan login: profil, kontrak aktif + sisa hari, dokumen (unduh). */
@Composable
fun EmploymentScreen(onBack: () -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val toast = rememberTgToastState()
    val vm = rememberResource("employment") { d.api.employment() }
    RefreshOnResume(vm)
    val state by vm.state.collectAsStateWithLifecycle()
    var busy by remember { mutableStateOf<Int?>(null) }

    EmploymentContent(
        state, onBack = onBack, onRetry = { vm.load() }, toast = toast, busyDocument = busy,
        onDownload = { doc ->
            if (busy == null) {
                busy = doc.id
                scope.launch {
                    runCatching {
                        val name = "dokumen-${(doc.type ?: "file").lowercase()}-${doc.id}"
                        d.api.employmentDocument(doc, Downloads.tempDir(context), name)
                    }.onSuccess { f -> Downloads.announce(scope, toast, context, Downloads.save(context, f)) }
                        .onFailure { toast.show(it.message ?: "Gagal mengunduh dokumen.", tone = TgTint.Red) }
                    busy = null
                }
            }
        },
    )
}

/** Hijau > 30 hari, kuning ≤ 30 hari, merah sudah lewat; abu-abu tanpa batas waktu. */
internal fun contractTint(daysLeft: Int?): TgTint = when {
    daysLeft == null -> TgTint.Gray
    daysLeft < 0 -> TgTint.Red
    daysLeft <= 30 -> TgTint.Yellow
    else -> TgTint.Green
}

private fun daysLeftLabel(daysLeft: Int?): String = when {
    daysLeft == null -> "Tanpa batas waktu"
    daysLeft < 0 -> "Berakhir ${-daysLeft} hari lalu"
    daysLeft == 0 -> "Berakhir hari ini"
    else -> "Sisa $daysLeft hari"
}

@Composable
internal fun EmploymentContent(
    state: UiState<Employment>,
    onBack: () -> Unit,
    onRetry: () -> Unit,
    onDownload: (EmploymentDocument) -> Unit,
    toast: TgToastState? = null,
    busyDocument: Int? = null,
) {
    HrisScaffold("Data Kepegawaian", onBack, toast) { mod ->
        StateContent(state, onRetry, mod) { e ->
            LazyColumn(
                contentPadding = PaddingValues(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3_5),
                verticalArrangement = Arrangement.spacedBy(TgSpace.cardGap),
            ) {
                item(key = "contract") { ContractHero(e.contract) }
                e.employee?.let { p ->
                    item(key = "profile") {
                        TgCard {
                            CardTitle(p.name ?: "-", subtitle = listOfNotNull(p.code, p.title).joinToString(" · ").ifBlank { null })
                            Spacer(Modifier.height(TgSpace.s1_5))
                            val rows = listOfNotNull(
                                p.department?.let { "Departemen" to it },
                                p.position?.let { "Jabatan" to it },
                                p.employmentStatus?.let { "Status kepegawaian" to it },
                                p.joinedAt?.let { "Bergabung" to (Fmt.date(it) + (p.tenureLabel?.let { t -> " · $t" } ?: "")) },
                                p.nik?.let { "NIK" to it },
                                p.npwp?.let { "NPWP" to it },
                                p.bank?.takeIf { !it.name.isNullOrBlank() || !it.accountNumber.isNullOrBlank() }?.let { b ->
                                    "Rekening gaji" to (listOfNotNull(b.name, b.accountNumber).joinToString(" · ") + (b.accountHolder?.let { " a.n. $it" } ?: ""))
                                },
                            )
                            if (rows.isEmpty()) MutedText("Data pribadi belum dilengkapi HR.")
                            rows.forEachIndexed { i, (k, v) -> DetailRow(k, v, divider = i < rows.lastIndex) }
                        }
                    }
                }
                item(key = "documents") { DocumentsCard(e.documents, onDownload, busyDocument) }
                item(key = "end") { Spacer(Modifier.height(TgSpace.s2)) }
            }
        }
    }
}

@Composable
private fun ContractHero(k: EmploymentContract?) {
    val c = TgTheme.colors
    val days = k?.daysLeft?.toInt()
    HeroPanel(tint = if (k == null) TgTint.Gray else contractTint(if (k.endDate == null) null else days)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text("Kontrak kerja", style = TgTheme.type.label(3), color = c.colorMuted, modifier = Modifier.weight(1f))
            if (k != null) TgBadge(k.typeLabel ?: k.type ?: "-", theme = contractTint(if (k.endDate == null) null else days), icon = Icons.Outlined.Badge)
        }
        if (k == null) {
            Text("Belum ada kontrak aktif", style = TgTheme.type.h4, color = c.color)
            MutedText("Hubungi HR bila data kontrak Anda belum tercatat.")
        } else {
            Text(daysLeftLabel(if (k.endDate == null) null else days), style = TgTheme.type.stat(8), color = c.color)
            Spacer(Modifier.height(TgSpace.s1))
            Text(
                listOfNotNull(
                    k.number,
                    Fmt.date(k.startDate) + " — " + (k.endDate?.let { Fmt.date(it) } ?: "seterusnya"),
                ).joinToString(" · "),
                style = TgTheme.type.small, color = c.colorMuted,
            )
        }
    }
}

@Composable
private fun DocumentsCard(docs: List<EmploymentDocument>, onDownload: (EmploymentDocument) -> Unit, busy: Int?) {
    TgCard {
        CardTitle("Dokumen", subtitle = if (docs.isEmpty()) null else "${docs.size} dokumen")
        Spacer(Modifier.height(TgSpace.s2))
        if (docs.isEmpty()) {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(TgSpace.s3)) {
                TgIconTile(Icons.Outlined.FolderOff, theme = TgTint.Gray)
                MutedText("Belum ada dokumen yang diunggah HR.")
            }
        }
        docs.forEachIndexed { i, doc ->
            if (i > 0) TgSeparator()
            Row(
                Modifier.padding(vertical = TgSpace.s2),
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(TgSpace.s3),
            ) {
                TgIconTile(Icons.Outlined.Description, theme = TgTint.Blue)
                Column(Modifier.weight(1f)) {
                    Text(doc.typeLabel ?: doc.type ?: "Dokumen", style = TgTheme.type.label(4), color = TgTheme.colors.color)
                    val meta = listOfNotNull(doc.number, doc.expiresAt?.let { "berlaku s/d " + Fmt.date(it) }).joinToString(" · ")
                    if (meta.isNotBlank()) MutedText(meta)
                }
                if (doc.hasFile) TgButton(
                    "Unduh", { onDownload(doc) }, variant = TgButtonVariant.Outlined, size = TgControlSize.S3,
                    iconLeft = Icons.Outlined.Download, loading = busy == doc.id, enabled = busy == null,
                ) else TgBadge("Tanpa file", theme = TgTint.Gray)
            }
        }
    }
}
