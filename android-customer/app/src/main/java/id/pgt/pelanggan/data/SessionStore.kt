package id.pgt.pelanggan.data

import android.content.Context
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import id.pgt.pelanggan.BuildConfig
import kotlinx.serialization.builtins.ListSerializer
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

/**
 * Penyimpanan sesi: alamat server, token Sanctum (AES-GCM, kunci di Android Keystore),
 * perusahaan ("a"/"b"), ringkasan pelanggan & akun tertaut (JSON, untuk tampilan cepat saat buka).
 */
class SessionStore(context: Context) {
    private val prefs = context.getSharedPreferences("session", Context.MODE_PRIVATE)

    var serverUrl: String
        get() = prefs.getString(KEY_SERVER, null)?.takeIf { it.isNotBlank() } ?: BuildConfig.DEFAULT_SERVER
        set(value) {
            val v = normalizeServer(value)
            if (v.isBlank() || v == BuildConfig.DEFAULT_SERVER) prefs.edit().remove(KEY_SERVER).apply()
            else prefs.edit().putString(KEY_SERVER, v).apply()
        }

    /** true bila server diganti manual (mode uji). */
    val isCustomServer: Boolean get() = prefs.contains(KEY_SERVER)

    var lastPhone: String
        get() = prefs.getString(KEY_PHONE, "") ?: ""
        set(value) = prefs.edit().putString(KEY_PHONE, value).apply()

    /** "a" / "b" dari balasan login; dikirim sebagai header X-Company. */
    var company: String?
        get() = prefs.getString(KEY_COMPANY, null)
        set(value) = prefs.edit().apply { if (value == null) remove(KEY_COMPANY) else putString(KEY_COMPANY, value) }.apply()

    var token: String?
        get() = prefs.getString(KEY_TOKEN, null)?.let { runCatching { decrypt(it) }.getOrNull() }
        set(value) {
            if (value == null) prefs.edit().remove(KEY_TOKEN).apply()
            else prefs.edit().putString(KEY_TOKEN, encrypt(value)).apply()
        }

    var customer: Customer?
        get() = prefs.getString(KEY_CUSTOMER, null)?.let { runCatching { AppJson.decodeFromString(Customer.serializer(), it) }.getOrNull() }
        set(value) = prefs.edit().apply {
            if (value == null) remove(KEY_CUSTOMER) else putString(KEY_CUSTOMER, AppJson.encodeToString(Customer.serializer(), value))
        }.apply()

    var linkedAccounts: List<LinkedAccount>
        get() = prefs.getString(KEY_LINKED, null)?.let {
            runCatching { AppJson.decodeFromString(ListSerializer(LinkedAccount.serializer()), it) }.getOrNull()
        } ?: emptyList()
        set(value) = prefs.edit().putString(KEY_LINKED, AppJson.encodeToString(ListSerializer(LinkedAccount.serializer()), value)).apply()

    /** Hapus semua data sesi (server & nomor terakhir tetap). */
    fun clear() {
        prefs.edit().remove(KEY_TOKEN).remove(KEY_CUSTOMER).remove(KEY_LINKED).remove(KEY_COMPANY).apply()
    }

    private fun key(): SecretKey {
        val ks = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        (ks.getKey(ALIAS, null) as? SecretKey)?.let { return it }
        val gen = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore")
        gen.init(
            KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
                .build()
        )
        return gen.generateKey()
    }

    private fun encrypt(plain: String): String {
        val cipher = Cipher.getInstance("AES/GCM/NoPadding").apply { init(Cipher.ENCRYPT_MODE, key()) }
        val out = cipher.iv + cipher.doFinal(plain.toByteArray())
        return Base64.encodeToString(out, Base64.NO_WRAP)
    }

    private fun decrypt(encoded: String): String {
        val raw = Base64.decode(encoded, Base64.NO_WRAP)
        val cipher = Cipher.getInstance("AES/GCM/NoPadding")
        cipher.init(Cipher.DECRYPT_MODE, key(), GCMParameterSpec(128, raw, 0, 12))
        return String(cipher.doFinal(raw, 12, raw.size - 12))
    }

    companion object {
        private const val KEY_SERVER = "server"
        private const val KEY_TOKEN = "token"
        private const val KEY_PHONE = "phone"
        private const val KEY_COMPANY = "company"
        private const val KEY_CUSTOMER = "customer"
        private const val KEY_LINKED = "linked"
        private const val ALIAS = "pgt-pelanggan-session"

        fun normalizeServer(input: String): String {
            var url = input.trim().trimEnd('/')
            if (url.isNotEmpty() && !url.startsWith("http://") && !url.startsWith("https://")) url = "https://$url"
            return url
        }
    }
}
