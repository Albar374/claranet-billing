package id.pgt.pelanggan.ui.tickets

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Star
import androidx.compose.material.icons.outlined.StarOutline
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.safeCall
import id.pgt.pelanggan.ui.common.SectionCard
import id.pgt.pelanggan.ui.common.toast
import kotlinx.coroutines.launch

private val StarColor = Color(0xFFF59E0B)

/**
 * Kartu survei kepuasan (GET /csat/pending → POST /csat/{id}).
 * CSAT: bintang 1–5 + aspek (opsional) + komentar. NPS: skala 0–10 + komentar.
 * [onSubmitted] dipanggil setelah server menerima jawaban (atau survei ternyata sudah dijawab/kedaluwarsa).
 */
@Composable
fun SurveyCard(survey: Survey, onSubmitted: () -> Unit, modifier: Modifier = Modifier) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var score by remember(survey.id) { mutableIntStateOf(-1) }
    val aspects = remember(survey.id) { mutableStateMapOf<String, Int>() }
    var comment by remember(survey.id) { mutableStateOf("") }
    var sending by remember(survey.id) { mutableStateOf(false) }

    SectionCard(modifier) {
        Text(
            survey.title ?: if (survey.isNps) "Survei Kepuasan Layanan" else "Bagaimana layanan kami?",
            style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold,
        )
        val sub = listOfNotNull(survey.ticketTypeLabel, survey.ticketNumber).joinToString(" · ")
        if (sub.isNotBlank()) Text(sub, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.primary)
        survey.question?.let {
            Spacer(Modifier.height(4.dp))
            Text(it, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        Spacer(Modifier.height(12.dp))

        if (survey.isNps) {
            NpsScale(survey.scale.min, survey.scale.max, score) { score = it }
            Spacer(Modifier.height(4.dp))
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                Text("Tidak mungkin", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text("Sangat mungkin", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        } else {
            StarRow(score, survey.scale.max.coerceAtLeast(1), size = 40) { score = it }
            if (survey.aspects.isNotEmpty()) {
                Spacer(Modifier.height(12.dp))
                survey.aspects.forEach { a ->
                    Text(a.label, style = MaterialTheme.typography.bodySmall)
                    StarRow(aspects[a.key] ?: 0, 5, size = 28) { aspects[a.key] = it }
                    Spacer(Modifier.height(4.dp))
                }
            }
        }

        Spacer(Modifier.height(8.dp))
        OutlinedTextField(
            value = comment, onValueChange = { if (it.length <= 1000) comment = it },
            label = { Text("Komentar (opsional)") }, modifier = Modifier.fillMaxWidth(), minLines = 2, maxLines = 5,
        )
        Spacer(Modifier.height(12.dp))
        Button(
            onClick = {
                if (score < survey.scale.min) {
                    toast(context, if (survey.isNps) "Silakan pilih nilai 0-10." else "Silakan pilih jumlah bintang.")
                    return@Button
                }
                sending = true
                scope.launch {
                    val r = safeCall { TicketApi.submitSurvey(survey, score, aspects.toMap(), comment) }
                    sending = false
                    when (r) {
                        is ApiResult.Success -> {
                            toast(context, r.data.message ?: "Terima kasih atas penilaian Anda.")
                            onSubmitted()
                        }
                        is ApiResult.Error -> {
                            toast(context, r.message)
                            if (r.message.contains("sudah dijawab") || r.message.contains("sudah habis")) onSubmitted()
                        }
                    }
                }
            },
            enabled = !sending, modifier = Modifier.fillMaxWidth(),
        ) {
            if (sending) CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp, color = MaterialTheme.colorScheme.onPrimary)
            else Text("Kirim Penilaian")
        }
    }
}

@Composable
private fun StarRow(value: Int, max: Int, size: Int, onChange: (Int) -> Unit) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        for (i in 1..max) {
            Icon(
                if (i <= value) Icons.Filled.Star else Icons.Outlined.StarOutline,
                contentDescription = "$i bintang",
                tint = if (i <= value) StarColor else MaterialTheme.colorScheme.outline,
                modifier = Modifier.size(size.dp).clickable { onChange(i) }.padding(2.dp),
            )
        }
    }
}

@Composable
private fun NpsScale(min: Int, max: Int, value: Int, onChange: (Int) -> Unit) {
    // 0–10 = 11 tombol → dua baris agar muat di layar sempit.
    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
        (min..max).toList().chunked(6).forEach { row ->
            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                row.forEach { n ->
                    val selected = n == value
                    val color = when {
                        n <= 6 -> Color(0xFFEF4444)
                        n <= 8 -> Color(0xFFF59E0B)
                        else -> Color(0xFF22C55E)
                    }
                    Box(
                        Modifier.size(40.dp)
                            .background(if (selected) color else Color.Transparent, CircleShape)
                            .border(1.dp, if (selected) color else MaterialTheme.colorScheme.outlineVariant, CircleShape)
                            .clickable { onChange(n) },
                        contentAlignment = Alignment.Center,
                    ) {
                        Text("$n", color = if (selected) Color.White else MaterialTheme.colorScheme.onSurface, fontWeight = FontWeight.SemiBold)
                    }
                }
            }
        }
    }
}

/**
 * Muat survei yang menunggu jawaban (GET /csat/pending) lalu tampilkan kartunya.
 * [ticketId] != null → hanya survei untuk tiket itu. Tidak tampil apa pun bila fitur mati, kosong, atau gagal.
 */
@Composable
fun PendingSurveys(ticketId: Long? = null, modifier: Modifier = Modifier, reloadKey: Any? = null) {
    var items by remember { mutableStateOf<List<Survey>>(emptyList()) }
    LaunchedEffect(ticketId, reloadKey) {
        val r = safeCall { TicketApi.pendingSurveys() }
        if (r is ApiResult.Success && r.data.enabled) {
            items = r.data.items.filter { ticketId == null || it.ticketId == ticketId }
        }
    }
    if (items.isEmpty()) return
    Column(modifier, verticalArrangement = Arrangement.spacedBy(12.dp)) {
        items.forEach { s -> SurveyCard(s, onSubmitted = { items = items.filter { it.id != s.id } }) }
    }
}
