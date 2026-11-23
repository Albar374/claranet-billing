package id.pgt.pelanggan.ui.common

import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.widget.Toast
import id.pgt.pelanggan.PelangganApp

/** Buka URL di browser/aplikasi lain. Path relatif ("/daftar") ditempel ke server aktif. */
fun openUrl(context: Context, url: String) {
    val full = if (url.startsWith("/")) PelangganApp.instance.api.serverUrl + url else url
    try {
        context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(full)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
    } catch (e: ActivityNotFoundException) {
        Toast.makeText(context, "Tidak ada aplikasi untuk membuka tautan ini.", Toast.LENGTH_SHORT).show()
    }
}

/** Buka chat WhatsApp ke nomor (08xx/62xx) dengan pesan opsional. */
fun openWhatsApp(context: Context, phone: String, text: String = "") {
    var p = phone.filter { it.isDigit() }
    if (p.startsWith("0")) p = "62" + p.drop(1)
    openUrl(context, "https://wa.me/$p" + if (text.isNotBlank()) "?text=" + Uri.encode(text) else "")
}

fun dialPhone(context: Context, phone: String) {
    try {
        context.startActivity(Intent(Intent.ACTION_DIAL, Uri.parse("tel:$phone")).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
    } catch (_: ActivityNotFoundException) { }
}

fun toast(context: Context, message: String) = Toast.makeText(context, message, Toast.LENGTH_SHORT).show()
