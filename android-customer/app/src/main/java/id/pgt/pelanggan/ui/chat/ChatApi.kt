package id.pgt.pelanggan.ui.chat

import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.data.FlexLong
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

// Bentuk JSON: kontrak K1 (GET/POST /api/pelanggan/chat, POST chat/cs).

@Serializable
data class ChatConversation(
    val id: FlexLong? = null,
    /** open | closed */
    val status: String? = null,
    /** ai = dijawab asisten; waiting = minta CS, menunggu; agent = CS manusia sudah membalas */
    val mode: String = "ai",
    @SerialName("assistant_name") val assistantName: String? = null,
    @SerialName("agent_name") val agentName: String? = null,
)

@Serializable
data class ChatMessage(
    val id: FlexLong = 0,
    /** me | ai | agent | system */
    val from: String = "system",
    @SerialName("sender_name") val senderName: String? = null,
    val text: String = "",
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class ChatResponse(
    val success: Boolean = true,
    val enabled: Boolean = true,
    @SerialName("poll_seconds") val pollSeconds: Int = 4,
    val conversation: ChatConversation? = null,
    val unread: Int = 0,
    @SerialName("latest_id") val latestId: FlexLong = 0,
    val messages: List<ChatMessage> = emptyList(),
)

@Serializable
data class ChatSendResponse(val success: Boolean = true, val message: ChatMessage? = null)

@Serializable
data class ChatCsResponse(val success: Boolean = true, val conversation: ChatConversation? = null)

object ChatApi {
    private val api get() = PelangganApp.instance.api

    // GET /api/pelanggan/chat[?after_id=N] — tanpa after_id → 50 pesan terakhir. Menandai balasan terbaca.
    suspend fun fetch(afterId: Long?): ChatResponse = api.get("chat", mapOf("after_id" to afterId))

    // POST /api/pelanggan/chat {text} (1..2000)
    suspend fun send(text: String): ChatSendResponse = api.post("chat", buildJsonObject { put("text", text) })

    // POST /api/pelanggan/chat/cs — minta CS manusia
    suspend fun requestCs(): ChatCsResponse = api.post("chat/cs")
}

/** Layar Chat CS sedang tampil (dibaca NotificationPoller agar tidak memunculkan notifikasi `chat_reply`). */
object ChatPresence {
    @Volatile
    var visible: Boolean = false
}
