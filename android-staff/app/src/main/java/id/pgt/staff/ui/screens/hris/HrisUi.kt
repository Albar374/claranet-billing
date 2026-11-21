package id.pgt.staff.ui.screens.hris

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.automirrored.outlined.ArrowForward
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.PathEffect
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.semantics.clearAndSetSemantics
import id.pgt.staff.ui.ds.motion.TgAnimatedCounter
import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.shimmerSheen
import id.pgt.staff.ui.ds.tgShadow
import id.pgt.staff.ui.components.Fmt
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.KeyboardDoubleArrowDown
import androidx.compose.material.icons.outlined.KeyboardDoubleArrowUp
import androidx.compose.material.icons.outlined.DragHandle
import androidx.compose.material3.Icon
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import id.pgt.staff.ui.components.BackTopBar
import id.pgt.staff.ui.ds.TgBadge
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgRadius
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgToastHost
import id.pgt.staff.ui.ds.TgToastState

/**
 * Kerangka layar turunan area HRIS/teknisi: latar `page`, [BackTopBar] (TgTopBar + inset),
 * aksi utama lengket di bawah ([bottom]), host toast DS.
 */
@Composable
internal fun HrisScaffold(
    title: String,
    onBack: () -> Unit,
    toast: TgToastState?,
    subtitle: String? = null,
    actions: @Composable RowScope.() -> Unit = {},
    bottom: (@Composable ColumnScope.() -> Unit)? = null,
    content: @Composable (Modifier) -> Unit,
) {
    Box(Modifier.fillMaxSize()) {
        Scaffold(
            containerColor = TgTheme.colors.page,
            topBar = { BackTopBar(title, onBack, subtitle = subtitle, actions = actions) },
            bottomBar = { if (bottom != null) BottomActionBar(content = bottom) },
        ) { pad -> content(Modifier.padding(pad)) }
        if (toast != null) TgToastHost(toast)
    }
}

/** Bilah aksi bawah: garis atas + latar halaman, aman untuk navigasi & keyboard. */
@Composable
internal fun BottomActionBar(content: @Composable ColumnScope.() -> Unit) {
    Column(Modifier.fillMaxWidth().background(TgTheme.colors.page)) {
        TgSeparator()
        Column(
            Modifier.fillMaxWidth().navigationBarsPadding().imePadding().padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3),
            verticalArrangement = Arrangement.spacedBy(TgSpace.s2),
            content = content,
        )
    }
}

/** Baris "label → nilai" di dalam kartu/sheet detail. */
@Composable
internal fun DetailRow(label: String, value: String, divider: Boolean = true) {
    val c = TgTheme.colors
    Column(Modifier.fillMaxWidth().padding(vertical = TgSpace.s2)) {
        Text(label, style = TgTheme.type.small, color = c.colorMuted)
        Text(value, style = TgTheme.type.paragraph, color = c.color)
    }
    if (divider) TgSeparator()
}

/** Judul kartu (heading 5) yang dibaca TalkBack sebagai heading. */
@Composable
internal fun CardTitle(text: String, modifier: Modifier = Modifier, subtitle: String? = null) {
    Column(modifier) {
        Text(text, style = TgTheme.type.h6, color = TgTheme.colors.color, modifier = Modifier.semantics { heading() })
        if (subtitle != null) Text(subtitle, style = TgTheme.type.small, color = TgTheme.colors.colorMuted)
    }
}

/** Teks sekunder (muted). */
@Composable
internal fun MutedText(text: String, modifier: Modifier = Modifier, maxLines: Int = Int.MAX_VALUE) {
    Text(text, style = TgTheme.type.small, color = TgTheme.colors.colorMuted, modifier = modifier, maxLines = maxLines, overflow = TextOverflow.Ellipsis)
}

/** Lampiran terpilih: ikon + nama file + tombol hapus (48dp). */
@Composable
internal fun AttachmentRow(name: String, icon: ImageVector, onRemove: () -> Unit) {
    val c = TgTheme.colors
    val shape = RoundedCornerShape(TgRadius.r4)
    Row(
        Modifier.fillMaxWidth().background(c.color(2), shape).border(1.dp, c.borderColor, shape).padding(start = TgSpace.s3),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Icon(icon, contentDescription = null, tint = c.colorMuted, modifier = Modifier.size(20.dp))
        Text(name, style = TgTheme.type.paragraph, color = c.color, maxLines = 1, overflow = TextOverflow.Ellipsis,
            modifier = Modifier.weight(1f).padding(horizontal = TgSpace.s2))
        TgIconButton(Icons.Outlined.Close, contentDescription = "Hapus lampiran", onClick = onRemove)
    }
}

/** Warna prioritas tiket (high/urgent = merah, medium = oranye, lainnya/kosong = abu). */
internal fun priorityTint(priority: String?): TgTint = when (priority?.lowercase()) {
    "urgent", "critical", "high", "tinggi" -> TgTint.Red
    "medium", "normal", "sedang" -> TgTint.Orange
    else -> TgTint.Gray
}

/** Badge prioritas tiket (high/urgent = merah, medium = oranye, low = abu). */
@Composable
internal fun PriorityBadge(priority: String?) {
    val p = priority?.lowercase() ?: return
    val (label, icon) = when (priorityTint(p)) {
        TgTint.Red -> "Prioritas tinggi" to Icons.Outlined.KeyboardDoubleArrowUp
        TgTint.Orange -> "Prioritas sedang" to Icons.Outlined.DragHandle
        else -> "Prioritas rendah" to Icons.Outlined.KeyboardDoubleArrowDown
    }
    TgBadge(label, theme = priorityTint(p), icon = icon)
}

/** Strip prioritas vertikal bergradien (tepi kiri kartu tiket); dekoratif — prioritas tetap dibaca lewat [PriorityBadge]. */
@Composable
internal fun PriorityStrip(priority: String?, modifier: Modifier = Modifier) {
    val set = TgTheme.colors.tint(priorityTint(priority))
    Box(
        modifier.width(4.dp).fillMaxHeight().clip(RoundedCornerShape(TgRadius.full))
            .background(Brush.verticalGradient(listOf(set.c(9), set.c(7)))),
    )
}

/**
 * Nominal sebagai tampilan utama: "Rp" kecil muted + angka besar tabular.
 * [style] menentukan ukuran angka (default h4).
 */
@Composable
internal fun AmountText(
    amount: Double?,
    modifier: Modifier = Modifier,
    style: TextStyle = TgTheme.type.h4,
    color: Color = TgTheme.colors.color,
    animated: Boolean = false,
) {
    val full = Fmt.money(amount)
    val number = full.removePrefix("Rp").trim().ifBlank { full }
    Row(modifier.clearAndSetSemantics { contentDescription = full }, verticalAlignment = Alignment.Bottom) {
        if (full.startsWith("Rp")) {
            Text("Rp", style = TgTheme.type.label(3), color = TgTheme.colors.colorMuted, modifier = Modifier.padding(end = TgSpace.s1, bottom = TgSpace.s1))
        }
        // Counter bergulir (digit roll) untuk nominal hero; reduce motion ⇒ teks statis (diatur TgAnimatedCounter).
        if (animated && amount != null) {
            TgAnimatedCounter(
                amount.toLong(), style = style, color = color,
                format = { v -> Fmt.money(v.toDouble()).removePrefix("Rp").trim() },
            )
        } else {
            Text(number, style = style.merge(TgTheme.type.tabular), color = color, maxLines = 1)
        }
    }
}

/**
 * Panel hero ringkasan: latar tint lembut (`surface1`), tepi tipis, radius kartu.
 * Satu tingkat saja — isi langsung teks/angka, bukan kartu di dalam kartu.
 */
@Composable
internal fun HeroPanel(modifier: Modifier = Modifier, tint: TgTint = TgTint.Blue, content: @Composable ColumnScope.() -> Unit) {
    val set = TgTheme.colors.tint(tint)
    val shape = RoundedCornerShape(TgRadius.card)
    Column(
        // Hero masuk sekali (rotationX→0 + fade) lalu kilau diagonal sekali; keduanya mati saat reduce motion.
        modifier.fillMaxWidth().enter3d(0).tgShadow(TgTheme.shadow.sm, shape).clip(shape)
            .shimmerSheen(shape = shape)
            .background(Brush.linearGradient(listOf(set.c(2), set.c(3))))
            .border(1.dp, set.c(5), shape)
            .padding(horizontal = TgSpace.cardPadding, vertical = TgSpace.s4),
        content = content,
    )
}

/** Angka ringkas di hero: label kecil di atas, nilai tabular di bawah. */
@Composable
internal fun HeroStat(label: String, value: String, modifier: Modifier = Modifier, style: TextStyle = TgTheme.type.h5) {
    Column(modifier.semantics(mergeDescendants = true) {}) {
        Text(label, style = TgTheme.type.small, color = TgTheme.colors.colorMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Text(value, style = style.merge(TgTheme.type.tabular), color = TgTheme.colors.color, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

/** Satu "jam" koreksi: label kecil + jam besar tabular; kosong = "—". */
@Composable
internal fun ClockTile(label: String, time: String?, modifier: Modifier = Modifier, tint: TgTint = TgTint.Blue) {
    val c = TgTheme.colors
    val set = c.tint(tint)
    val shape = RoundedCornerShape(TgRadius.r4)
    val filled = !time.isNullOrBlank()
    Row(
        modifier.clip(shape).background(if (filled) set.c(2) else c.color(2)).border(1.dp, if (filled) set.c(5) else c.borderColor, shape)
            .padding(horizontal = TgSpace.s3, vertical = TgSpace.s2_5)
            .semantics(mergeDescendants = true) { contentDescription = "$label ${time?.ifBlank { null } ?: "tidak diubah"}" },
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(Modifier.size(8.dp).background(if (filled) set.c(9) else c.color(6), CircleShape))
        Column(Modifier.padding(start = TgSpace.s2_5)) {
            Text(label, style = TgTheme.type.caption, color = c.colorMuted)
            Text(time?.ifBlank { null } ?: "—", style = TgTheme.type.h5.merge(TgTheme.type.tabular), color = if (filled) c.color else c.colorMuted)
        }
    }
}

/** Pasangan jam Masuk → Pulang (koreksi absensi). */
@Composable
internal fun ClockPair(checkIn: String?, checkOut: String?, modifier: Modifier = Modifier) {
    Row(modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(TgSpace.s2)) {
        ClockTile("Masuk", checkIn, Modifier.weight(1f), TgTint.Green)
        Icon(Icons.AutoMirrored.Outlined.ArrowForward, contentDescription = null, tint = TgTheme.colors.colorMuted, modifier = Modifier.size(16.dp))
        ClockTile("Pulang", checkOut, Modifier.weight(1f), TgTint.Blue)
    }
}

/** Garis putus-putus (gaya struk). */
@Composable
internal fun DashedDivider(modifier: Modifier = Modifier, color: Color = TgTheme.colors.color(7)) {
    Canvas(modifier.fillMaxWidth().height(1.dp)) {
        drawLine(
            color, Offset(0f, size.height / 2), Offset(size.width, size.height / 2), strokeWidth = size.height,
            pathEffect = PathEffect.dashPathEffect(floatArrayOf(6.dp.toPx(), 4.dp.toPx())),
        )
    }
}
