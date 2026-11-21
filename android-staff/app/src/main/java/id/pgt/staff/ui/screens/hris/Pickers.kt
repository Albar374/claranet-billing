package id.pgt.staff.ui.screens.hris

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.CalendarMonth
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.SelectableDates
import androidx.compose.material3.Text
import androidx.compose.material3.TimePicker
import androidx.compose.material3.TimePickerDefaults
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.material3.rememberTimePickerState
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import id.pgt.staff.ui.components.ErrorState
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.LoadingSkeleton
import id.pgt.staff.ui.components.UiState
import id.pgt.staff.ui.ds.TgButton
import id.pgt.staff.ui.ds.TgButtonVariant
import id.pgt.staff.ui.ds.TgControlSize
import id.pgt.staff.ui.ds.TgIconButton
import id.pgt.staff.ui.ds.TgLabel
import id.pgt.staff.ui.ds.TgSheet
import id.pgt.staff.ui.ds.TgSize
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneOffset

/**
 * Pemicu pemilih bergaya `TgInput` (label di atas, kotak surface1 + border, ikon kanan).
 * Ketuk membuka pemilih; tombol hapus 48dp terpisah bila [onClear] & ada nilai.
 */
@Composable
fun PickerField(label: String, value: String, modifier: Modifier, icon: ImageVector, onClear: (() -> Unit)? = null, onClick: () -> Unit) {
    val c = TgTheme.colors
    val th = c.neutral.surface1
    val size = TgControlSize.S4
    val shape = RoundedCornerShape(size.radius)
    Column(modifier, verticalArrangement = Arrangement.spacedBy(TgSpace.s1_5)) {
        TgLabel(label)
        Row(
            Modifier.fillMaxWidth().heightIn(min = TgSize.touch)
                .background(th.background, shape).border(1.dp, th.borderColor, shape),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Row(
                Modifier.weight(1f).heightIn(min = TgSize.touch)
                    .clickable(role = Role.Button, onClickLabel = "Pilih $label", onClick = onClick)
                    .semantics { contentDescription = "$label: ${value.ifEmpty { "belum dipilih" }}" }
                    .padding(start = size.paddingH, end = TgSpace.s2),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Text(
                    value.ifEmpty { "Pilih…" }, style = TgTheme.type.body(size.fontStepPublic()),
                    color = if (value.isEmpty()) th.placeholderColor else th.color,
                    maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f),
                )
                if (onClear == null || value.isEmpty()) Icon(icon, contentDescription = null, tint = c.colorMuted, modifier = Modifier.size(size.icon))
            }
            if (onClear != null && value.isNotEmpty()) TgIconButton(Icons.Outlined.Close, contentDescription = "Kosongkan $label", onClick = onClear)
        }
    }
}

private fun TgControlSize.fontStepPublic(): Int = when (this) {
    TgControlSize.S2 -> 2; TgControlSize.S3 -> 3; TgControlSize.S4 -> 4; TgControlSize.S5 -> 5; TgControlSize.S6 -> 6
}

@Composable
fun DateField(label: String, iso: String?, modifier: Modifier = Modifier, onClick: () -> Unit) =
    PickerField(label, iso?.let { Fmt.date(it) } ?: "", modifier, Icons.Outlined.CalendarMonth, onClick = onClick)

@Composable
fun TimeField(label: String, hhmm: String, modifier: Modifier = Modifier, onClear: () -> Unit, onClick: () -> Unit) =
    PickerField(label, hhmm, modifier, Icons.Outlined.Schedule, onClear = onClear, onClick = onClick)

/** Aksi bawah sheet pemilih: Batal (outlined) + Pilih (solid biru), rata kanan. */
@Composable
private fun PickerActions(onDismiss: () -> Unit, onPick: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().padding(top = TgSpace.s3),
        horizontalArrangement = Arrangement.spacedBy(TgSpace.s2, Alignment.End),
    ) {
        TgButton("Batal", onDismiss, variant = TgButtonVariant.Outlined)
        TgButton("Pilih", onPick, theme = TgTint.Blue, solid = true)
    }
}

/** Pemilih tanggal dalam [TgSheet]; [maxToday] = tanggal masa depan tidak bisa dipilih. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DatePickerSheet(initial: String, maxToday: Boolean = true, onDismiss: () -> Unit, onPick: (String) -> Unit) {
    val todayMs = LocalDate.now().atStartOfDay().toInstant(ZoneOffset.UTC).toEpochMilli()
    val state = rememberDatePickerState(
        initialSelectedDateMillis = LocalDate.parse(initial).atStartOfDay().toInstant(ZoneOffset.UTC).toEpochMilli(),
        selectableDates = object : SelectableDates {
            override fun isSelectableDate(utcTimeMillis: Long) = !maxToday || utcTimeMillis <= todayMs
        },
    )
    TgSheet(onDismiss = onDismiss, title = "Pilih tanggal") {
        DatePicker(
            state, title = null, showModeToggle = false,
            colors = DatePickerDefaults.colors(containerColor = TgTheme.colors.background),
            modifier = Modifier.fillMaxWidth(),
        )
        PickerActions(onDismiss) {
            state.selectedDateMillis?.let { onPick(Instant.ofEpochMilli(it).atZone(ZoneOffset.UTC).toLocalDate().toString()) }
            onDismiss()
        }
    }
}

/** Pemilih jam (24 jam) dalam [TgSheet]. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun TimePickerSheet(initial: String, onDismiss: () -> Unit, onPick: (String) -> Unit) {
    val (h, m) = initial.split(":").map { it.toIntOrNull() ?: 0 }.let { (it.getOrNull(0) ?: 8) to (it.getOrNull(1) ?: 0) }
    val state = rememberTimePickerState(initialHour = h, initialMinute = m, is24Hour = true)
    TgSheet(onDismiss = onDismiss, title = "Pilih jam") {
        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
            TimePicker(state, colors = TimePickerDefaults.colors(containerColor = TgTheme.colors.background))
        }
        PickerActions(onDismiss) { onPick("%02d:%02d".format(state.hour, state.minute)); onDismiss() }
    }
}

/**
 * Versi stateless dari [id.pgt.staff.ui.components.ResourceContent]: menerima [UiState] langsung sehingga layar
 * bisa dipratinjau tanpa jaringan. Perilaku identik (skeleton → error + coba lagi → konten + tarik-muat-ulang).
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun <T> StateContent(
    state: UiState<T>,
    onRetry: () -> Unit,
    modifier: Modifier = Modifier,
    skeletonCards: Int = 3,
    content: @Composable (T) -> Unit,
) {
    when (state) {
        UiState.Loading -> LoadingSkeleton(modifier, skeletonCards)
        is UiState.Error -> Box(modifier.fillMaxSize().verticalScroll(rememberScrollState())) { ErrorState(state.message, onRetry = onRetry) }
        is UiState.Content -> PullToRefreshBox(isRefreshing = state.refreshing, onRefresh = onRetry, modifier = modifier.fillMaxSize()) { content(state.data) }
    }
}
