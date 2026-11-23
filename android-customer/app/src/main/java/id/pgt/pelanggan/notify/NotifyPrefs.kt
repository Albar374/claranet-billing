package id.pgt.pelanggan.notify

import android.content.Context
import androidx.core.content.edit
import id.pgt.pelanggan.data.SessionStore

/**
 * Status poller notifikasi (prefs terpisah "notify", bukan bagian sesi).
 *
 * `last_notif_id` hanya disimpan untuk SATU akun aktif ([accountKey] = perusahaan + id pelanggan).
 * Akun berganti / logout → state dibuang → poll berikutnya inisialisasi ulang (hanya simpan latest_id,
 * tanpa memunculkan notifikasi lama).
 */
class NotifyPrefs(context: Context) {
    private val prefs = context.getSharedPreferences("notify", Context.MODE_PRIVATE)

    /** Sakelar pengguna di layar Akun (bawaan: aktif). */
    var userEnabled: Boolean
        get() = prefs.getBoolean(KEY_USER_ENABLED, true)
        set(value) = prefs.edit { putBoolean(KEY_USER_ENABLED, value) }

    /** `enabled` terakhir dari server (fitur dimatikan penyedia → false). */
    var serverEnabled: Boolean
        get() = prefs.getBoolean(KEY_SERVER_ENABLED, true)
        set(value) = prefs.edit { putBoolean(KEY_SERVER_ENABLED, value) }

    /** `poll_minutes` terakhir dari server (minimum 15, batas WorkManager). */
    var pollMinutes: Int
        get() = prefs.getInt(KEY_POLL_MINUTES, MIN_POLL_MINUTES)
        set(value) = prefs.edit { putInt(KEY_POLL_MINUTES, value.coerceAtLeast(MIN_POLL_MINUTES)) }

    /** Interval periodic work yang sedang terjadwal (untuk tahu kapan perlu dijadwalkan ulang). */
    var scheduledMinutes: Int
        get() = prefs.getInt(KEY_SCHEDULED, 0)
        set(value) = prefs.edit { putInt(KEY_SCHEDULED, value) }

    /** Dialog penjelasan izin notifikasi (Android 13+) sudah pernah ditampilkan. */
    var permissionAsked: Boolean
        get() = prefs.getBoolean(KEY_PERM_ASKED, false)
        set(value) = prefs.edit { putBoolean(KEY_PERM_ASKED, value) }

    /** id notifikasi terakhir yang sudah diproses untuk [account]; null = belum diinisialisasi. */
    fun lastId(account: String): Long? =
        if (prefs.getString(KEY_ACCOUNT, null) == account && prefs.contains(KEY_LAST_ID)) prefs.getLong(KEY_LAST_ID, 0) else null

    fun setLastId(account: String, id: Long) = prefs.edit {
        putString(KEY_ACCOUNT, account)
        putLong(KEY_LAST_ID, id)
    }

    /** Buang state akun (logout / ganti akun). Pengaturan pengguna tetap. */
    fun resetAccount() = prefs.edit {
        remove(KEY_ACCOUNT)
        remove(KEY_LAST_ID)
        remove(KEY_SERVER_ENABLED)
        remove(KEY_POLL_MINUTES)
    }

    companion object {
        const val MIN_POLL_MINUTES = 15
        private const val KEY_USER_ENABLED = "user_enabled"
        private const val KEY_SERVER_ENABLED = "server_enabled"
        private const val KEY_POLL_MINUTES = "poll_minutes"
        private const val KEY_SCHEDULED = "scheduled_minutes"
        private const val KEY_PERM_ASKED = "permission_asked"
        private const val KEY_ACCOUNT = "account"
        private const val KEY_LAST_ID = "last_notif_id"

        /** Kunci akun aktif: "<perusahaan>:<id pelanggan>", null bila belum login. */
        fun accountKey(session: SessionStore): String? {
            if (session.token == null) return null
            val id = session.customer?.id ?: return null
            return "${session.company ?: "a"}:$id"
        }
    }
}
