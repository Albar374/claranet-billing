package id.pgt.pelanggan.notify

import android.Manifest
import android.annotation.SuppressLint
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.ExistingWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import id.pgt.pelanggan.BuildConfig
import id.pgt.pelanggan.MainActivity
import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.R
import id.pgt.pelanggan.data.AppJson
import id.pgt.pelanggan.data.FlexLong
import id.pgt.pelanggan.ui.chat.ChatPresence
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import okhttp3.Request
import java.time.Instant
import java.time.OffsetDateTime
import java.util.concurrent.TimeUnit

/** Path feed RELATIF terhadap `/api/pelanggan/` (lihat ApiClient). Ubah di sini bila path server berubah. */
const val NOTIF_FEED_PATH = "notifikasi/feed"

@Serializable
data class FeedTarget(val screen: String? = null, val id: FlexLong? = null)

@Serializable
data class FeedItem(
    val id: FlexLong = 0,
    val type: String? = null,
    val title: String? = null,
    val body: String? = null,
    val url: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    val target: FeedTarget? = null,
)

/** GET [NOTIF_FEED_PATH]?after_id=N. Tanpa after_id → data kosong, hanya latest_id (inisialisasi). */
@Serializable
data class FeedResponse(
    val enabled: Boolean = true,
    @SerialName("poll_minutes") val pollMinutes: Int = NotifyPrefs.MIN_POLL_MINUTES,
    @SerialName("latest_id") val latestId: FlexLong = 0,
    @SerialName("unread_count") val unreadCount: Int = 0,
    val data: List<FeedItem> = emptyList(),
)

/**
 * Notifikasi HP tanpa Firebase: polling feed tiap [NotifyPrefs.pollMinutes] menit (PeriodicWork unik)
 * + sekali saat aplikasi ke depan / login ([runNow]).
 *
 * - Belum login / sakelar pengguna mati → tidak melakukan apa pun.
 * - Server lama (404), 401, jaringan → diam, coba lagi di jadwal berikutnya (tanpa logout paksa).
 * - Pertama kali untuk akun aktif → hanya simpan latest_id.
 * - `enabled:false` dari server → tidak menampilkan apa pun, cek ulang jarang ([DISABLED_POLL_MINUTES]).
 */
class NotificationPoller(context: Context, params: WorkerParameters) : CoroutineWorker(context, params) {

    override suspend fun doWork(): Result {
        lock.withLock { runCatching { poll(applicationContext) } }
        return Result.success()
    }

    companion object {
        private const val PERIODIC = "notif-poll"
        private const val ONCE = "notif-poll-now"
        private const val MAX_SHOWN = 5
        private const val MORE_ID = -1
        private const val TAG = "feed"
        /** Fitur dimatikan server → tetap cek sesekali agar tahu bila diaktifkan lagi. */
        private const val DISABLED_POLL_MINUTES = 360
        private const val FOREGROUND_MIN_GAP_MS = 60_000L

        private val lock = Mutex()
        @Volatile private var lastForegroundRun = 0L

        private val network = Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build()

        /** Jadwalkan / perbarui / batalkan PeriodicWork sesuai sesi, sakelar pengguna & setelan server. */
        fun schedule(context: Context) {
            val prefs = NotifyPrefs(context)
            val wm = WorkManager.getInstance(context)
            if (!prefs.userEnabled || NotifyPrefs.accountKey(PelangganApp.instance.session) == null) {
                wm.cancelUniqueWork(PERIODIC)
                prefs.scheduledMinutes = 0
                return
            }
            val minutes = if (prefs.serverEnabled) prefs.pollMinutes else DISABLED_POLL_MINUTES
            val policy = if (prefs.scheduledMinutes == minutes) ExistingPeriodicWorkPolicy.KEEP else ExistingPeriodicWorkPolicy.UPDATE
            wm.enqueueUniquePeriodicWork(
                PERIODIC, policy,
                PeriodicWorkRequestBuilder<NotificationPoller>(minutes.toLong(), TimeUnit.MINUTES).setConstraints(network).build(),
            )
            prefs.scheduledMinutes = minutes
        }

        /** Poll sekali sekarang (aplikasi ke depan / setelah login). [force] = abaikan jeda minimum. */
        fun runNow(context: Context, force: Boolean = false) {
            val now = System.currentTimeMillis()
            if (!force && now - lastForegroundRun < FOREGROUND_MIN_GAP_MS) return
            if (!NotifyPrefs(context).userEnabled || NotifyPrefs.accountKey(PelangganApp.instance.session) == null) return
            lastForegroundRun = now
            WorkManager.getInstance(context).enqueueUniqueWork(
                ONCE, ExistingWorkPolicy.KEEP,
                OneTimeWorkRequestBuilder<NotificationPoller>().setConstraints(network).build(),
            )
        }

        /** Dipanggil saat sesi berubah (login, ganti akun, logout, 401). */
        fun onSessionChanged(context: Context) {
            if (NotifyPrefs.accountKey(PelangganApp.instance.session) == null) {
                val wm = WorkManager.getInstance(context)
                wm.cancelUniqueWork(PERIODIC)
                wm.cancelUniqueWork(ONCE)
                NotifyPrefs(context).apply { resetAccount(); scheduledMinutes = 0 }
                NotificationManagerCompat.from(context).cancelAll()
            } else {
                schedule(context)
                runNow(context, force = true)
            }
        }

        /** Sakelar "Notifikasi" di layar Akun. */
        fun setUserEnabled(context: Context, on: Boolean) {
            NotifyPrefs(context).userEnabled = on
            if (on) {
                schedule(context)
                runNow(context, force = true)
            } else {
                schedule(context) // membatalkan periodic
                WorkManager.getInstance(context).cancelUniqueWork(ONCE)
            }
        }

        /** Izin & sakelar sistem notifikasi aplikasi aktif. */
        fun canPost(context: Context): Boolean {
            if (Build.VERSION.SDK_INT >= 33 &&
                ContextCompat.checkSelfPermission(context, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED
            ) return false
            return NotificationManagerCompat.from(context).areNotificationsEnabled()
        }

        private suspend fun poll(context: Context) {
            val prefs = NotifyPrefs(context)
            if (!prefs.userEnabled) return
            val app = PelangganApp.instance
            val session = app.session
            val account = NotifyPrefs.accountKey(session) ?: return
            val token = session.token ?: return
            val last = prefs.lastId(account)

            val api = app.api
            // Token dikirim manual (sendToken=false) agar 401 di latar belakang tidak memaksa logout.
            val req = Request.Builder()
                .url(api.url(NOTIF_FEED_PATH, mapOf("after_id" to last)))
                .get()
                .header("Authorization", "Bearer $token")
                .build()
            val res = try {
                AppJson.decodeFromString(FeedResponse.serializer(), api.execute(req, sendToken = false))
            } catch (_: Exception) {
                return // 404 (server lama) / 401 / jaringan / format → diam, coba lagi nanti
            }
            // Akun berganti saat request berjalan → buang hasil.
            if (NotifyPrefs.accountKey(session) != account) return

            val poll = res.pollMinutes.coerceAtLeast(NotifyPrefs.MIN_POLL_MINUTES)
            val changed = prefs.serverEnabled != res.enabled || prefs.pollMinutes != poll
            prefs.serverEnabled = res.enabled
            prefs.pollMinutes = poll
            if (changed) schedule(context)

            if (last == null) {
                prefs.setLastId(account, res.latestId.coerceAtLeast(0))
                return
            }
            // latest_id di bawah id tersimpan (data server direset) → ikuti server tanpa menampilkan apa pun.
            if (res.latestId in 0 until last && res.data.isEmpty()) {
                prefs.setLastId(account, res.latestId)
                return
            }
            val all = res.data.filter { it.id > last }.sortedBy { it.id }
            prefs.setLastId(account, maxOf(last, res.latestId, all.maxOfOrNull { it.id } ?: 0))
            // Layar Chat CS sedang terbuka → balasan chat sudah terlihat di layar, jangan munculkan notifikasi.
            val items = if (ChatPresence.visible) all.filterNot { isChat(it) } else all
            if (!res.enabled || items.isEmpty() || !canPost(context)) return
            show(context, account, items)
        }

        private fun isChat(item: FeedItem): Boolean =
            item.target?.screen == "chat" || item.type.orEmpty().startsWith("chat")

        @SuppressLint("MissingPermission") // dicek di canPost()
        private fun show(context: Context, account: String, items: List<FeedItem>) {
            NotifyChannels.ensure(context)
            val nm = NotificationManagerCompat.from(context)
            val shown = items.takeLast(MAX_SHOWN)
            val rest = items.size - shown.size
            try {
                shown.forEach { item ->
                    val screen = item.target?.screen?.takeIf { it.isNotBlank() } ?: NotifTarget.screenFromType(item.type)
                    val id = item.target?.id?.takeIf { it > 0 } ?: NotifTarget.idFromUrl(screen, item.url)
                    val channelScreen = if (screen == "notifications") NotifTarget.screenFromType(item.type) else screen
                    val title = item.title?.takeIf { it.isNotBlank() } ?: BuildConfig.APP_NAME
                    val body = item.body.orEmpty()
                    val b = builder(context, NotifyChannels.forNotif(channelScreen, item.type), NotifTarget(screen, id, account), item.id.toInt())
                        .setContentTitle(title)
                        .setContentText(body)
                        .setStyle(NotificationCompat.BigTextStyle().bigText(body))
                    parseTime(item.createdAt)?.let { b.setWhen(it).setShowWhen(true) }
                    nm.notify(TAG, item.id.toInt(), b.build())
                }
                if (rest > 0) {
                    val b = builder(context, NotifyChannels.INFO, NotifTarget("notifications", null, account), MORE_ID)
                        .setContentTitle("dan $rest notifikasi lain")
                        .setContentText("Ketuk untuk melihat semua notifikasi.")
                    nm.notify(TAG, MORE_ID, b.build())
                }
            } catch (_: SecurityException) {
                // izin dicabut di tengah jalan
            }
        }

        private fun builder(context: Context, channel: String, target: NotifTarget, requestCode: Int): NotificationCompat.Builder {
            val intent = target.toIntent(
                Intent(context, MainActivity::class.java)
                    .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP)
            )
            val pi = PendingIntent.getActivity(
                context, requestCode, intent, PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT,
            )
            return NotificationCompat.Builder(context, channel)
                .setSmallIcon(R.drawable.ic_stat_notify)
                .setColor(ContextCompat.getColor(context, R.color.brand))
                .setAutoCancel(true)
                .setContentIntent(pi)
        }

        private fun parseTime(iso: String?): Long? {
            if (iso.isNullOrBlank()) return null
            return runCatching { OffsetDateTime.parse(iso).toInstant().toEpochMilli() }.getOrNull()
                ?: runCatching { Instant.parse(iso).toEpochMilli() }.getOrNull()
        }
    }
}
