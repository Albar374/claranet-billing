package id.pgt.pelanggan.ui.chat

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.Send
import androidx.compose.material.icons.automirrored.outlined.Chat
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.HourglassTop
import androidx.compose.material.icons.outlined.Schedule
import androidx.compose.material.icons.outlined.SmartToy
import androidx.compose.material.icons.outlined.SupportAgent
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilledIconButton
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.SuggestionChip
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.repeatOnLifecycle
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.navigation.NavController
import id.pgt.pelanggan.ui.common.AppScaffold
import id.pgt.pelanggan.ui.common.ErrorBox
import id.pgt.pelanggan.ui.common.LoadingBox
import id.pgt.pelanggan.ui.common.LocaleID
import id.pgt.pelanggan.ui.common.toast
import id.pgt.pelanggan.ui.nav.Routes
import kotlinx.coroutines.delay
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneId
import java.time.format.DateTimeFormatter

private val QUICK_SUGGESTIONS = listOf("Cek tagihan saya", "Internet saya lambat/mati", "Info paket", "Cara bayar")
private val TIME = DateTimeFormatter.ofPattern("HH.mm", LocaleID)
private val DAY = DateTimeFormatter.ofPattern("EEEE, d MMMM yyyy", LocaleID)

/** Baris daftar chat: pemisah tanggal, pesan server, pesan tertunda, indikator mengetik. */
private sealed interface ChatRow {
    val key: String
    data class Day(val label: String) : ChatRow { override val key = "d:$label" }
    data class Msg(val m: ChatMessage) : ChatRow { override val key = "m:${m.id}" }
    data class Pending(val p: PendingMessage) : ChatRow { override val key = "p:${p.localId}" }
    data object Typing : ChatRow { override val key = "typing" }
}

@Composable
fun ChatScreen(nav: NavController) {
    val vm: ChatViewModel = viewModel()
    val context = LocalContext.current
    val lifecycle = LocalLifecycleOwner.current.lifecycle

    // Polling hanya saat layar tampil (STARTED); berhenti otomatis saat aplikasi ke latar belakang.
    LaunchedEffect(lifecycle) {
        lifecycle.repeatOnLifecycle(Lifecycle.State.STARTED) {
            ChatPresence.visible = true
            try {
                while (true) {
                    vm.poll()
                    if (vm.disabledMessage != null) break
                    delay(vm.pollSeconds * 1000L)
                }
            } finally {
                ChatPresence.visible = false
            }
        }
    }
    LaunchedEffect(vm.lastError) {
        vm.lastError?.let { toast(context, it); vm.lastError = null }
    }

    var confirmCs by remember { mutableStateOf(false) }

    AppScaffold("Chat CS", nav) { pad ->
        Box(Modifier.padding(pad).fillMaxSize()) {
            val disabled = vm.disabledMessage
            when {
                disabled != null -> DisabledView(disabled) { nav.navigate(Routes.CONTACT) { launchSingleTop = true } }
                !vm.loaded && vm.loadError != null -> ErrorBox(vm.loadError!!, retry = { vm.retryLoad() })
                !vm.loaded -> LoadingBox()
                else -> Column(Modifier.fillMaxSize().imePadding()) {
                    ModeHeader(vm.conversation, vm.requestingCs) { confirmCs = true }
                    HorizontalDivider()
                    MessageList(vm, Modifier.weight(1f))
                    InputBar(enabled = !vm.sending, onSend = { vm.send(it) })
                }
            }
        }
    }

    if (confirmCs) AlertDialog(
        onDismissRequest = { confirmCs = false },
        icon = { Icon(Icons.Outlined.SupportAgent, null) },
        title = { Text("Bicara dengan CS?") },
        text = { Text("Percakapan akan diteruskan ke Customer Service kami. Asisten otomatis berhenti menjawab dan CS akan membalas secepatnya pada jam kerja.") },
        confirmButton = {
            TextButton(onClick = {
                confirmCs = false
                vm.requestCs { err -> toast(context, err ?: "Permintaan diteruskan ke CS.") }
            }) { Text("Ya, hubungkan") }
        },
        dismissButton = { TextButton(onClick = { confirmCs = false }) { Text("Batal") } },
    )
}

@Composable
private fun DisabledView(message: String, onContact: () -> Unit) {
    Column(
        Modifier.fillMaxSize().padding(32.dp),
        verticalArrangement = Arrangement.Center,
        horizontalAlignment = Alignment.CenterHorizontally,
    ) {
        Icon(Icons.AutoMirrored.Outlined.Chat, null, Modifier.size(56.dp), tint = MaterialTheme.colorScheme.outline)
        Spacer(Modifier.height(12.dp))
        Text(message, textAlign = TextAlign.Center, color = MaterialTheme.colorScheme.onSurfaceVariant)
        Spacer(Modifier.height(16.dp))
        OutlinedButton(onClick = onContact) { Text("Hubungi Kami") }
    }
}

@Composable
private fun ModeHeader(conv: ChatConversation?, requesting: Boolean, onRequestCs: () -> Unit) {
    val mode = conv?.mode ?: "ai"
    val assistant = conv?.assistantName?.takeIf { it.isNotBlank() } ?: "MyAssistant"
    val (icon, text) = when (mode) {
        "waiting" -> Icons.Outlined.HourglassTop to "Menunggu CS…"
        "agent" -> Icons.Outlined.SupportAgent to ("Terhubung dengan CS " + (conv?.agentName?.takeIf { it.isNotBlank() } ?: "")).trim()
        else -> Icons.Outlined.SmartToy to "Dijawab $assistant — asisten otomatis"
    }
    Surface(color = MaterialTheme.colorScheme.surfaceVariant.copy(alpha = 0.5f)) {
        Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 8.dp), verticalAlignment = Alignment.CenterVertically) {
            Icon(icon, null, Modifier.size(20.dp), tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.width(8.dp))
            Text(text, style = MaterialTheme.typography.bodySmall, modifier = Modifier.weight(1f))
            if (mode == "ai") TextButton(onClick = onRequestCs, enabled = !requesting, contentPadding = PaddingValues(horizontal = 8.dp)) {
                if (requesting) CircularProgressIndicator(Modifier.size(16.dp), strokeWidth = 2.dp)
                else Text("Bicara dengan CS")
            }
        }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun MessageList(vm: ChatViewModel, modifier: Modifier) {
    val rows = buildRows(vm.messages, vm.pending, vm.assistantTyping)
    val state = rememberLazyListState()
    // Auto-scroll ke bawah saat ada baris baru.
    LaunchedEffect(rows.size, rows.lastOrNull()?.key) {
        if (rows.isNotEmpty()) state.animateScrollToItem(rows.size - 1)
    }
    val assistant = vm.conversation?.assistantName?.takeIf { it.isNotBlank() } ?: "MyAssistant"

    if (rows.isEmpty()) {
        Column(
            modifier.fillMaxWidth().padding(24.dp),
            verticalArrangement = Arrangement.Center,
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Icon(Icons.Outlined.SmartToy, null, Modifier.size(48.dp), tint = MaterialTheme.colorScheme.primary)
            Spacer(Modifier.height(8.dp))
            Text("Halo! Saya $assistant.", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
            Text(
                "Tanyakan tagihan, gangguan internet, paket, atau cara bayar. Butuh manusia? Ketuk \"Bicara dengan CS\".",
                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center,
            )
            Spacer(Modifier.height(16.dp))
            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp, Alignment.CenterHorizontally)) {
                QUICK_SUGGESTIONS.forEach { s ->
                    SuggestionChip(onClick = { vm.send(s) }, label = { Text(s) }, enabled = !vm.sending)
                }
            }
        }
        return
    }

    LazyColumn(modifier.fillMaxWidth(), state = state, contentPadding = PaddingValues(horizontal = 12.dp, vertical = 8.dp),
        verticalArrangement = Arrangement.spacedBy(6.dp)) {
        items(rows, key = { it.key }) { r ->
            when (r) {
                is ChatRow.Day -> DaySeparator(r.label)
                is ChatRow.Msg -> MessageBubble(r.m, assistant)
                is ChatRow.Pending -> PendingBubble(r.p, onRetry = { vm.retry(r.p) }, onDiscard = { vm.discard(r.p) })
                ChatRow.Typing -> TypingBubble(assistant)
            }
        }
    }
}

private fun buildRows(messages: List<ChatMessage>, pending: List<PendingMessage>, typing: Boolean): List<ChatRow> {
    val out = ArrayList<ChatRow>(messages.size + pending.size + 4)
    var lastDay: LocalDate? = null
    val today = LocalDate.now()
    fun day(d: LocalDate) {
        if (d == lastDay) return
        lastDay = d
        out += ChatRow.Day(
            when (d) {
                today -> "Hari ini"
                today.minusDays(1) -> "Kemarin"
                else -> d.format(DAY)
            }
        )
    }
    messages.forEach { m ->
        ChatViewModel.parseMs(m.createdAt)?.let { day(Instant.ofEpochMilli(it).atZone(ZoneId.systemDefault()).toLocalDate()) }
        out += ChatRow.Msg(m)
    }
    pending.forEach { p ->
        day(Instant.ofEpochMilli(p.sentAtMs).atZone(ZoneId.systemDefault()).toLocalDate())
        out += ChatRow.Pending(p)
    }
    if (typing) out += ChatRow.Typing
    return out
}

private fun timeOf(iso: String?): String =
    ChatViewModel.parseMs(iso)?.let { Instant.ofEpochMilli(it).atZone(ZoneId.systemDefault()).format(TIME) }.orEmpty()

@Composable
private fun DaySeparator(label: String) {
    Box(Modifier.fillMaxWidth().padding(vertical = 6.dp), contentAlignment = Alignment.Center) {
        Text(
            label, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.background(MaterialTheme.colorScheme.surfaceVariant, RoundedCornerShape(10.dp))
                .padding(horizontal = 10.dp, vertical = 3.dp),
        )
    }
}

@Composable
private fun MessageBubble(m: ChatMessage, assistant: String) {
    when (m.from) {
        "system" -> Box(Modifier.fillMaxWidth().padding(horizontal = 24.dp), contentAlignment = Alignment.Center) {
            Text(
                m.text, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                textAlign = TextAlign.Center,
            )
        }
        "me" -> MineBubble(m.text, timeOf(m.createdAt), status = null)
        else -> {
            val isAgent = m.from == "agent"
            val name = m.senderName?.takeIf { it.isNotBlank() } ?: if (isAgent) "CS" else assistant
            TheirBubble(name, if (isAgent) Icons.Outlined.SupportAgent else Icons.Outlined.SmartToy, isAgent) {
                Text(m.text, style = MaterialTheme.typography.bodyMedium)
                Text(
                    timeOf(m.createdAt), style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.align(Alignment.End),
                )
            }
        }
    }
}

@Composable
private fun TheirBubble(name: String, icon: ImageVector, agent: Boolean, content: @Composable androidx.compose.foundation.layout.ColumnScope.() -> Unit) {
    val avatarBg = if (agent) MaterialTheme.colorScheme.tertiaryContainer else MaterialTheme.colorScheme.primaryContainer
    val avatarFg = if (agent) MaterialTheme.colorScheme.onTertiaryContainer else MaterialTheme.colorScheme.onPrimaryContainer
    Row(Modifier.fillMaxWidth().padding(end = 48.dp), verticalAlignment = Alignment.Top) {
        Box(Modifier.size(30.dp).background(avatarBg, CircleShape), contentAlignment = Alignment.Center) {
            Icon(icon, null, Modifier.size(18.dp), tint = avatarFg)
        }
        Spacer(Modifier.width(6.dp))
        Column {
            Text(name, style = MaterialTheme.typography.labelSmall, fontWeight = FontWeight.SemiBold,
                color = if (agent) MaterialTheme.colorScheme.tertiary else MaterialTheme.colorScheme.primary)
            Column(
                Modifier.background(MaterialTheme.colorScheme.surface, RoundedCornerShape(4.dp, 16.dp, 16.dp, 16.dp))
                    .padding(horizontal = 12.dp, vertical = 8.dp),
                content = content,
            )
        }
    }
}

@Composable
private fun MineBubble(text: String, time: String, status: (@Composable () -> Unit)?, modifier: Modifier = Modifier) {
    Box(Modifier.fillMaxWidth().padding(start = 56.dp), contentAlignment = Alignment.CenterEnd) {
        Column(
            modifier.widthIn(min = 64.dp)
                .background(MaterialTheme.colorScheme.primary, RoundedCornerShape(16.dp, 4.dp, 16.dp, 16.dp))
                .padding(horizontal = 12.dp, vertical = 8.dp),
        ) {
            Text(text, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onPrimary)
            Row(Modifier.align(Alignment.End), verticalAlignment = Alignment.CenterVertically) {
                if (status != null) status()
                if (time.isNotEmpty()) Text(time, style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onPrimary.copy(alpha = 0.8f))
            }
        }
    }
}

@Composable
private fun PendingBubble(p: PendingMessage, onRetry: () -> Unit, onDiscard: () -> Unit) {
    Column(Modifier.fillMaxWidth(), horizontalAlignment = Alignment.End) {
        MineBubble(
            p.text, "",
            status = {
                Icon(
                    if (p.failed) Icons.Outlined.ErrorOutline else Icons.Outlined.Schedule, null, Modifier.size(14.dp),
                    tint = MaterialTheme.colorScheme.onPrimary.copy(alpha = 0.8f),
                )
                Spacer(Modifier.width(4.dp))
                Text(if (p.failed) "Gagal" else "Mengirim…", style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onPrimary.copy(alpha = 0.8f))
            },
            modifier = if (p.failed) Modifier.clickable(onClick = onRetry) else Modifier,
        )
        if (p.failed) Row {
            TextButton(onClick = onDiscard) { Text("Hapus") }
            TextButton(onClick = onRetry) { Text("Coba lagi") }
        }
    }
}

@Composable
private fun TypingBubble(assistant: String) {
    TheirBubble(assistant, Icons.Outlined.SmartToy, agent = false) {
        Text("$assistant sedang mengetik…", style = MaterialTheme.typography.bodySmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

@Composable
private fun InputBar(enabled: Boolean, onSend: (String) -> Unit) {
    var text by rememberSaveable { mutableStateOf("") }
    val canSend = enabled && text.isNotBlank()
    Surface(tonalElevation = 2.dp) {
        Row(Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 8.dp), verticalAlignment = Alignment.Bottom) {
            OutlinedTextField(
                value = text,
                onValueChange = { text = it.take(ChatViewModel.MAX_LEN) },
                placeholder = { Text("Tulis pesan…") },
                maxLines = 5,
                shape = RoundedCornerShape(24.dp),
                modifier = Modifier.weight(1f),
            )
            Spacer(Modifier.width(8.dp))
            FilledIconButton(
                onClick = { onSend(text); text = "" },
                enabled = canSend,
                modifier = Modifier.padding(bottom = 4.dp).size(48.dp),
            ) {
                if (!enabled) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp)
                else Icon(Icons.AutoMirrored.Filled.Send, "Kirim")
            }
        }
    }
}

/** Tombol "Chat dengan CS" (dipakai Beranda & Hubungi Kami). */
@Composable
fun ChatCsButton(onClick: () -> Unit, modifier: Modifier = Modifier) {
    Button(onClick = onClick, modifier = modifier, shape = RoundedCornerShape(12.dp)) {
        Icon(Icons.AutoMirrored.Outlined.Chat, null, Modifier.size(18.dp))
        Spacer(Modifier.width(8.dp))
        Text("Chat dengan CS")
    }
}
