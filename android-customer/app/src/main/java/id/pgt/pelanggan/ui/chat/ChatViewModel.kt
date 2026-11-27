package id.pgt.pelanggan.ui.chat

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import id.pgt.pelanggan.data.ApiResult
import id.pgt.pelanggan.data.safeCall
import kotlinx.coroutines.launch
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import java.time.Instant
import java.time.OffsetDateTime

/** Pesan yang sedang/gagal dikirim (belum punya id server). */
data class PendingMessage(val localId: Long, val text: String, val failed: Boolean = false, val sentAtMs: Long = System.currentTimeMillis())

/**
 * State layar Chat CS. Polling dijalankan layar (lifecycle-aware) lewat [poll]; pesan digabung per id
 * sehingga hasil POST & polling yang tumpang tindih tidak dobel.
 */
class ChatViewModel : ViewModel() {
    /** null = belum dimuat. */
    var loaded by mutableStateOf(false); private set
    var loadError by mutableStateOf<String?>(null); private set
    /** Fitur mati di server (enabled:false, 403, atau 404 server lama). */
    var disabledMessage by mutableStateOf<String?>(null); private set
    var conversation by mutableStateOf<ChatConversation?>(null); private set
    var messages by mutableStateOf<List<ChatMessage>>(emptyList()); private set
    var pending by mutableStateOf<List<PendingMessage>>(emptyList()); private set
    var requestingCs by mutableStateOf(false); private set
    var pollSeconds by mutableStateOf(DEFAULT_POLL); private set
    /** Jam untuk indikator mengetik (diperbarui tiap poll). */
    var nowMs by mutableLongStateOf(System.currentTimeMillis()); private set
    /** Kapan pesan terakhir pelanggan terkirim dari HP ini (fallback bila created_at tak terbaca). */
    private var lastSentMs = 0L

    private var latestId = 0L
    private var localSeq = 0L
    private val pollLock = Mutex()

    val mode: String get() = conversation?.mode ?: "ai"
    val sending: Boolean get() = pending.any { !it.failed }

    /** Satu kali polling: pertama tanpa after_id, selanjutnya after_id=latest_id. */
    suspend fun poll(): Unit = pollLock.withLock {
        nowMs = System.currentTimeMillis()
        val after = if (loaded) latestId else null
        when (val r = safeCall { ChatApi.fetch(after) }) {
            is ApiResult.Success -> apply(r.data)
            is ApiResult.Error -> when {
                r.code == 404 && !loaded -> disabledMessage = "Fitur Chat CS belum tersedia di server ini."
                r.code == 403 -> disabledMessage = r.message.ifBlank { DISABLED }
                !loaded -> loadError = r.message
                // gagal di tengah jalan → diam, coba lagi di putaran berikutnya
                else -> Unit
            }
        }
    }

    fun retryLoad() {
        loadError = null
        viewModelScope.launch { poll() }
    }

    private fun apply(res: ChatResponse) {
        if (!res.enabled) {
            disabledMessage = DISABLED
            loaded = true
            return
        }
        disabledMessage = null
        loadError = null
        pollSeconds = res.pollSeconds.coerceIn(2, 60)
        res.conversation?.let { conversation = it }
        merge(res.messages)
        latestId = maxOf(latestId, res.latestId, res.messages.maxOfOrNull { it.id } ?: 0L)
        loaded = true
    }

    private fun merge(incoming: List<ChatMessage>) {
        if (incoming.isEmpty()) return
        val map = LinkedHashMap<Long, ChatMessage>()
        messages.forEach { map[it.id] = it }
        incoming.forEach { map[it.id] = it }
        messages = map.values.sortedBy { it.id }
    }

    fun send(text: String) {
        val t = text.trim().take(MAX_LEN)
        if (t.isEmpty()) return
        val p = PendingMessage(--localSeq, t)
        pending = pending + p
        submit(p)
    }

    fun retry(p: PendingMessage) {
        val again = p.copy(failed = false, sentAtMs = System.currentTimeMillis())
        pending = pending.map { if (it.localId == p.localId) again else it }
        submit(again)
    }

    fun discard(p: PendingMessage) {
        pending = pending.filterNot { it.localId == p.localId }
    }

    private fun submit(p: PendingMessage) {
        viewModelScope.launch {
            when (val r = safeCall { ChatApi.send(p.text) }) {
                is ApiResult.Success -> {
                    lastSentMs = System.currentTimeMillis()
                    nowMs = lastSentMs
                    r.data.message?.let { merge(listOf(it)) }
                    pending = pending.filterNot { it.localId == p.localId }
                    // latest_id sengaja tidak dinaikkan: balasan yang id-nya di antara tetap terambil polling.
                    viewModelScope.launch { poll() }
                }
                is ApiResult.Error -> {
                    if (r.code == 403) disabledMessage = r.message.ifBlank { DISABLED }
                    pending = pending.map { if (it.localId == p.localId) it.copy(failed = true) else it }
                    lastError = r.message
                }
            }
        }
    }

    /** Pesan error terakhir untuk toast (dikonsumsi layar). */
    var lastError by mutableStateOf<String?>(null)

    fun requestCs(onDone: (String?) -> Unit) {
        if (requestingCs) return
        requestingCs = true
        viewModelScope.launch {
            when (val r = safeCall { ChatApi.requestCs() }) {
                is ApiResult.Success -> {
                    r.data.conversation?.let { conversation = it }
                    poll()
                    onDone(null)
                }
                is ApiResult.Error -> onDone(r.message)
            }
            requestingCs = false
        }
    }

    /**
     * "MyAssistant sedang mengetik…": pesan terakhir dari pelanggan, mode ai, belum ada balasan, maks 60 detik.
     */
    val assistantTyping: Boolean
        get() {
            if (mode != "ai" || pending.isNotEmpty()) return false
            val last = messages.lastOrNull() ?: return false
            if (last.from != "me") return false
            val sent = parseMs(last.createdAt)?.let { maxOf(it, lastSentMs) } ?: lastSentMs
            if (sent <= 0) return false
            return nowMs - sent in -TYPING_MS..TYPING_MS
        }

    fun tick() {
        nowMs = System.currentTimeMillis()
    }

    companion object {
        const val DEFAULT_POLL = 4
        const val MAX_LEN = 2000
        const val TYPING_MS = 60_000L
        const val DISABLED = "Layanan Chat CS sedang tidak tersedia. Silakan hubungi kami lewat WhatsApp atau telepon."

        fun parseMs(iso: String?): Long? {
            if (iso.isNullOrBlank()) return null
            return runCatching { OffsetDateTime.parse(iso).toInstant().toEpochMilli() }.getOrNull()
                ?: runCatching { Instant.parse(iso).toEpochMilli() }.getOrNull()
        }
    }
}
