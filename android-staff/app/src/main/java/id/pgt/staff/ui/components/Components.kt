package id.pgt.staff.ui.components

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.CloudOff
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.HourglassTop
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Inbox
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material.icons.outlined.WarningAmber
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.Immutable
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import id.pgt.staff.BuildConfig
import id.pgt.staff.ui.ds.TgAvatar
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgCard
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgEmptyState
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.ds.TgListItem
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSectionHeader
import id.pgt.staff.ui.ds.TgSkeleton
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgSpinner
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.theme.LocalStatus
import id.pgt.staff.ui.theme.TabularStyle

/*
 * Komponen lama aplikasi — API publik tetap, implementasi memakai design system
 * Tamagui (`id.pgt.staff.ui.ds`). Layar baru sebaiknya memakai komponen Tg* langsung.
 */

/** Footer kecil hak cipta (tab Akun & Menu); tahun mengikuti jam perangkat. */
@Composable
fun CopyrightFooter(modifier: Modifier = Modifier) {
    val year = remember { java.time.Year.now().value }
    Text(
        "© $year ${when (BuildConfig.BRAND) { "clara" -> "ClaraNet"; "pgt" -> "PGT"; else -> "Skynet" }}",
        style = TgTheme.type.body(1),
        color = TgTheme.colors.colorMuted,
        textAlign = TextAlign.Center,
        modifier = modifier.fillMaxWidth().padding(vertical = 8.dp),
    )
}

/** Kartu standar = [TgCard] bordered (latar `background`, radius $5, border tema). */
@Composable
fun AppCard(
    modifier: Modifier = Modifier,
    onClick: (() -> Unit)? = null,
    padding: PaddingValues = PaddingValues(TgSpace.s3_5),
    content: @Composable ColumnScope.() -> Unit,
) {
    TgCard(modifier = modifier, onClick = onClick, padding = padding, content = content)
}

@Composable
fun SectionTitle(text: String, modifier: Modifier = Modifier, action: (@Composable RowScope.() -> Unit)? = null) {
    TgSectionHeader(text, modifier, action = action)
}

enum class Tone { Success, Warning, Orange, Danger, Neutral, Info }

/** Tone lama → tema warna Tamagui. */
fun Tone.tint(): TgTint = when (this) {
    Tone.Success -> TgTint.Green
    Tone.Warning -> TgTint.Yellow
    Tone.Orange -> TgTint.Orange
    Tone.Danger -> TgTint.Red
    Tone.Neutral -> TgTint.Gray
    Tone.Info -> TgTint.Blue
}

@Immutable
data class StatusSpec(val tone: Tone, val icon: ImageVector)

/** Status absensi/izin/tiket → warna + ikon (tidak pernah warna saja). */
fun statusSpec(status: String?): StatusSpec = when (status?.uppercase()) {
    "PRESENT", "APPROVED", "CLOSED", "SELESAI", "DONE", "APPROVED_GUDANG", "TRANSFERRED" -> StatusSpec(Tone.Success, Icons.Outlined.CheckCircle)
    "LATE", "PENDING", "WAITING", "PENDING_COORDINATOR", "PENDING_FINANCE" -> StatusSpec(Tone.Warning, Icons.Outlined.Schedule)
    "APPROVED_FINANCE" -> StatusSpec(Tone.Info, Icons.Outlined.HourglassTop)
    "EARLY_LEAVE" -> StatusSpec(Tone.Orange, Icons.Outlined.WarningAmber)
    "ABSENT", "REJECTED", "CANCELLED" -> StatusSpec(Tone.Danger, Icons.Outlined.ErrorOutline)
    "OPEN", "IN_PROGRESS", "PROSES", "ON_PROGRESS" -> StatusSpec(Tone.Info, Icons.Outlined.HourglassTop)
    else -> StatusSpec(Tone.Neutral, Icons.Outlined.Info)
}

/** (latar, teks) untuk tone — tema warna level surface1, kontras teks ≥4.5:1. */
@Composable
fun toneColors(tone: Tone): Pair<Color, Color> {
    val s = LocalStatus.current
    return when (tone) {
        Tone.Success -> s.successBg to s.success
        Tone.Warning -> s.warningBg to s.warning
        Tone.Orange -> s.orangeBg to s.orange
        Tone.Danger -> s.dangerBg to s.danger
        Tone.Neutral -> s.neutralBg to s.neutral
        Tone.Info -> s.infoBg to s.info
    }
}

@Composable
fun StatusBadge(label: String, status: String?, modifier: Modifier = Modifier) {
    val spec = statusSpec(status)
    TgBadge(label, modifier, theme = spec.tone.tint(), icon = spec.icon)
}

/** Ikon dalam kotak berwarna lembut (gaya ikon menu). */
@Composable
fun IconTile(icon: ImageVector, tone: Tone = Tone.Info, size: Dp = 40.dp) {
    TgIconTile(icon, theme = tone.tint(), size = size)
}

@Composable
fun Avatar(name: String, size: Dp = 40.dp) {
    TgAvatar(name, size = size)
}

/** Baris daftar standar = [TgListItem]: ikon, judul, keterangan, trailing. Tinggi minimum 56dp. */
@Composable
fun ListRow(
    title: String,
    modifier: Modifier = Modifier,
    subtitle: String? = null,
    leading: (@Composable () -> Unit)? = null,
    trailing: (@Composable () -> Unit)? = null,
    chevron: Boolean = false,
    onClick: (() -> Unit)? = null,
) {
    TgListItem(title, modifier, subtitle, leading, trailing, chevron, onClick)
}

/** Angka ringkas dengan label — dipakai dalam satu kartu. */
@Composable
fun Metric(value: String, label: String, modifier: Modifier = Modifier, tone: Tone? = null) {
    val color = tone?.let { toneColors(it).second } ?: TgTheme.colors.color
    Column(modifier) {
        Text(value, style = MaterialTheme.typography.titleLarge.merge(TabularStyle), color = color)
        Text(label, style = TgTheme.type.body(1), color = TgTheme.colors.colorMuted)
    }
}

/** Aksi utama: [TgButton] biru solid ukuran $5, lebar penuh. */
@Composable
fun PrimaryButton(text: String, onClick: () -> Unit, modifier: Modifier = Modifier, enabled: Boolean = true, loading: Boolean = false, icon: ImageVector? = null) {
    TgButton(
        text, onClick, modifier.fillMaxWidth(),
        theme = TgTint.Blue, solid = true, size = TgControlSize.S5,
        iconLeft = icon, enabled = enabled, loading = loading,
    )
}

/** Aksi sekunder: [TgButton] outlined ukuran $5. */
@Composable
fun SecondaryButton(text: String, onClick: () -> Unit, modifier: Modifier = Modifier, enabled: Boolean = true, icon: ImageVector? = null) {
    TgButton(
        text, onClick, modifier,
        variant = TgButtonVariant.Outlined, size = TgControlSize.S5,
        iconLeft = icon, enabled = enabled,
    )
}

/** Pita info / peringatan dalam halaman (tema warna surface1 + border). */
@Suppress("ModifierParameter") // signature publik dipertahankan
@Composable
fun Banner(text: String, tone: Tone = Tone.Info, modifier: Modifier = Modifier, action: (@Composable () -> Unit)? = null) {
    val set = TgTheme.colors.tint(tone.tint())
    val shape = RoundedCornerShape(TgRadius.r4)
    Row(
        modifier.fillMaxWidth().clip(shape).background(set.surface1.background)
            .border(1.dp, set.base.borderColor, shape)
            .padding(horizontal = TgSpace.s3, vertical = TgSpace.s2_5)
            .semantics { liveRegion = LiveRegionMode.Polite },
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(iconFor(tone), contentDescription = null, tint = set.surface1.color, modifier = Modifier.size(20.dp))
        Spacer(Modifier.width(TgSpace.s2_5))
        Text(text, color = set.surface1.color, style = TgTheme.type.body(3), modifier = Modifier.weight(1f))
        action?.invoke()
    }
}

private fun iconFor(tone: Tone): ImageVector = when (tone) {
    Tone.Success -> Icons.Outlined.CheckCircle
    Tone.Warning, Tone.Orange -> Icons.Outlined.WarningAmber
    Tone.Danger -> Icons.Outlined.ErrorOutline
    else -> Icons.Outlined.Info
}

// ── State views ─────────────────────────────────────────────────────────────
@Composable
fun SkeletonBlock(modifier: Modifier = Modifier, height: Dp = 16.dp) {
    TgSkeleton(modifier.fillMaxWidth(), height)
}

@Composable
fun LoadingSkeleton(modifier: Modifier = Modifier, cards: Int = 3) {
    Column(modifier.fillMaxWidth().padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        repeat(cards) {
            AppCard {
                SkeletonBlock(Modifier.fillMaxWidth(0.5f), 20.dp)
                Spacer(Modifier.height(12.dp))
                SkeletonBlock(height = 14.dp)
                Spacer(Modifier.height(8.dp))
                SkeletonBlock(Modifier.fillMaxWidth(0.7f), 14.dp)
            }
        }
    }
}

@Composable
fun ErrorState(message: String, onRetry: () -> Unit, modifier: Modifier = Modifier) {
    TgEmptyState(
        title = "Gagal memuat data",
        body = message,
        icon = Icons.Outlined.CloudOff,
        theme = TgTint.Red,
        modifier = modifier,
        action = { SecondaryButton("Coba lagi", onRetry) },
    )
}

@Suppress("ModifierParameter") // signature publik dipertahankan
@Composable
fun EmptyState(title: String, body: String? = null, modifier: Modifier = Modifier, icon: ImageVector = Icons.Outlined.Inbox, action: (@Composable () -> Unit)? = null) {
    TgEmptyState(title = title, modifier = modifier, body = body, icon = icon, action = action)
}

@Composable
fun FullScreenLoading() {
    Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { TgSpinner(large = true) }
}
