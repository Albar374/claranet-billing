package id.pgt.pelanggan.ui.info

import androidx.compose.animation.animateContentSize
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Campaign
import androidx.compose.material.icons.outlined.ExpandLess
import androidx.compose.material.icons.outlined.ExpandMore
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import coil.compose.AsyncImage
import id.pgt.pelanggan.data.Announcement
import id.pgt.pelanggan.data.CoreApi
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.EmptyBox
import id.pgt.pelanggan.ui.common.RefreshBox
import id.pgt.pelanggan.ui.common.ResultView
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.StatusColors
import id.pgt.pelanggan.ui.common.formatDate
import id.pgt.pelanggan.ui.common.plainText
import id.pgt.pelanggan.ui.common.rememberLoader

private fun typeStyle(type: String?): Triple<String, androidx.compose.ui.graphics.Color, androidx.compose.ui.graphics.Color>? {
    val (pair, label) = when (type?.lowercase()) {
        "info" -> StatusColors.info to "Info"
        "warning", "peringatan" -> StatusColors.warning to "Peringatan"
        "danger", "urgent", "penting" -> StatusColors.danger to "Penting"
        "success", "promo" -> StatusColors.success to (if (type == "promo") "Promo" else "Kabar baik")
        "maintenance" -> StatusColors.warning to "Pemeliharaan"
        null, "" -> return null
        else -> StatusColors.neutral to type.replaceFirstChar { it.uppercase() }
    }
    return Triple(label, pair.first, pair.second)
}

@Composable
fun AnnouncementsScreen(nav: NavController) {
    val loader = rememberLoader { CoreApi.announcements() }
    AppScaffold("Pengumuman", nav) { pad ->
        ResultView(loader.result, retry = { loader.reload() }, modifier = Modifier.padding(pad).fillMaxSize()) { list ->
            RefreshBox(loader.refreshing, { loader.reload(silent = true) }, Modifier.padding(pad).fillMaxSize()) {
                LazyColumn(
                    Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    if (list.isEmpty()) item { EmptyBox("Belum ada pengumuman.", Icons.Outlined.Campaign, Modifier.fillMaxWidth().padding(top = 48.dp)) }
                    items(list, key = { it.id }) { AnnouncementCard(it, initiallyExpanded = list.size == 1) }
                }
            }
        }
    }
}

@Composable
private fun AnnouncementCard(a: Announcement, initiallyExpanded: Boolean) {
    var expanded by rememberSaveable(a.id) { mutableStateOf(initiallyExpanded) }
    val body = plainText(a.body)
    val long = body.length > 160 || body.count { it == '\n' } > 2
    SectionCard(Modifier.animateContentSize(), onClick = if (long) ({ expanded = !expanded }) else null) {
        if (!a.imageUrl.isNullOrBlank()) {
            AsyncImage(
                a.imageUrl, contentDescription = a.title, contentScale = ContentScale.Crop,
                modifier = Modifier.fillMaxWidth().aspectRatio(16f / 9f).clip(RoundedCornerShape(12.dp)),
            )
            Spacer(Modifier.height(12.dp))
        }
        Row(verticalAlignment = Alignment.CenterVertically) {
            typeStyle(a.type)?.let { (label, bg, fg) ->
                Text(label, color = fg, style = MaterialTheme.typography.labelSmall, fontWeight = FontWeight.SemiBold,
                    modifier = Modifier.background(bg, RoundedCornerShape(50)).padding(horizontal = 8.dp, vertical = 2.dp))
                Spacer(Modifier.padding(start = 8.dp))
            }
            Text(formatDate(a.publishedAt), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        Spacer(Modifier.height(6.dp))
        Text(a.title, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
        if (body.isNotBlank()) {
            Spacer(Modifier.height(4.dp))
            Text(
                body, style = MaterialTheme.typography.bodyMedium,
                maxLines = if (expanded || !long) Int.MAX_VALUE else 3, overflow = TextOverflow.Ellipsis,
            )
        }
        if (long) {
            Spacer(Modifier.height(4.dp))
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(if (expanded) "Tutup" else "Selengkapnya", style = MaterialTheme.typography.labelLarge,
                    color = MaterialTheme.colorScheme.primary)
                Icon(if (expanded) Icons.Outlined.ExpandLess else Icons.Outlined.ExpandMore, null, tint = MaterialTheme.colorScheme.primary)
            }
        }
    }
}
