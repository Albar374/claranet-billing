package id.pgt.staff.ui.screens.absen

import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.EventBusy
import androidx.compose.material.icons.outlined.HourglassTop
import androidx.compose.material3.Scaffold
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import id.pgt.staff.data.History
import id.pgt.staff.deps
import id.pgt.staff.ui.components.BackTopBar
import id.pgt.staff.ui.components.EmptyState
import id.pgt.staff.ui.components.Fmt
import id.pgt.staff.ui.components.ResourceContent
import id.pgt.staff.ui.components.Tone
import id.pgt.staff.ui.components.rememberResource
import id.pgt.staff.ui.ds.TgIconTile
import id.pgt.staff.ui.ds.TgListItem
import id.pgt.staff.ui.ds.TgSectionHeader
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.ui.ds.TgTint
import id.pgt.staff.ui.ds.TgYGroup
import id.pgt.staff.ui.ds.motion.enter3d
import id.pgt.staff.ui.ds.motion.rememberTgEnterState
import java.time.LocalDate
import java.time.YearMonth

@Composable
fun HistoryScreen(onBack: () -> Unit) {
    val d = deps()
    var monthStr by rememberSaveable { mutableStateOf(YearMonth.now().toString()) }
    val month = YearMonth.parse(monthStr)
    val vm = rememberResource("history-$monthStr") { d.api.history(monthStr) }

    HistoryLayout(
        month = month,
        onPrev = { monthStr = month.minusMonths(1).toString() },
        onNext = { monthStr = month.plusMonths(1).toString() },
        onBack = onBack,
    ) {
        ResourceContent(vm) { h -> HistoryContent(h, month) }
    }
}

/** Kerangka layar riwayat: top bar + navigasi bulan. */
@Composable
fun HistoryLayout(month: YearMonth, onPrev: () -> Unit, onNext: () -> Unit, onBack: () -> Unit, body: @Composable ColumnScope.() -> Unit) {
    Scaffold(topBar = { BackTopBar("Riwayat absensi", onBack) }, containerColor = TgTheme.colors.page) { pad ->
        Column(Modifier.fillMaxSize().padding(pad)) {
            PeriodNavigator(
                Fmt.monthYear(month.atDay(1)), "Bulan sebelumnya", "Bulan berikutnya",
                onPrev = onPrev, onNext = onNext, nextEnabled = month < YearMonth.now(),
            )
            body()
        }
    }
}

/** Isi riwayat satu bulan (stateless): ringkasan + list bergrup per hari. */
@OptIn(ExperimentalFoundationApi::class)
@Composable
fun HistoryContent(h: History, month: YearMonth) {
    val today = LocalDate.now().toString()
    val enter = rememberTgEnterState()
    LazyColumn(contentPadding = PaddingValues(start = TgSpace.screenEdge, end = TgSpace.screenEdge, bottom = TgSpace.s5)) {
        item(key = "stats") {
            StatsCard(
                modifier = Modifier.enter3d(0, enter, "stats"),
                stats = listOf(
                    Stat("${h.stats.present}", "Hadir", Tone.Success),
                    Stat("${h.stats.late}", "Terlambat", Tone.Warning),
                    Stat("${h.stats.early}", "Pulang cepat", Tone.Orange),
                ),
                extra = {
                    Spacer(Modifier.height(TgSpace.s3_5))
                    TgSeparator()
                    Spacer(Modifier.height(TgSpace.s3_5))
                    MonthHeatmap(month, h.days)
                    Spacer(Modifier.height(TgSpace.s3))
                    HeatmapLegend()
                },
            )
        }
        if (h.days.isEmpty()) item(key = "empty") {
            EmptyState("Belum ada absensi", "Tidak ada catatan absensi pada ${Fmt.monthYear(month.atDay(1))}.", icon = Icons.Outlined.EventBusy)
        }
        h.days.forEachIndexed { i, day ->
            stickyHeader(key = "h-${day.date}") {
                TgSectionHeader(
                    Fmt.dayShort(day.date) + if (day.date == today) " · Hari ini" else "",
                    Modifier.fillMaxWidth().background(TgTheme.colors.page).padding(top = TgSpace.s3),
                )
            }
            item(key = day.date) {
                TgYGroup(Modifier.enter3d(i + 1, enter, day.date)) {
                    day.checkIn?.let { r -> item { RecordRow(r) } }
                    day.checkOut?.let { r -> item { RecordRow(r) } }
                    if (day.checkOut == null) item {
                        TgListItem(
                            "Belum check-out",
                            leading = { TgIconTile(Icons.Outlined.HourglassTop, theme = TgTint.Gray, size = 36.dp) },
                        )
                    }
                }
            }
        }
        item(key = "end") { Spacer(Modifier.height(TgSpace.s2)) }
    }
}
