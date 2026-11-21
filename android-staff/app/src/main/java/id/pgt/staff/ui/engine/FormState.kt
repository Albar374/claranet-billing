package id.pgt.staff.ui.engine

import android.content.Context
import android.net.Uri
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.snapshots.SnapshotStateList
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import id.pgt.staff.data.AppJson
import id.pgt.staff.data.ModuleField
import id.pgt.staff.data.ModulePayload
import id.pgt.staff.data.StoredFile
import id.pgt.staff.data.asText
import id.pgt.staff.data.storedFiles
import id.pgt.staff.ui.components.Files
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonArray
import kotlinx.serialization.json.buildJsonObject
import java.io.File

/** Tipe yang nilainya daftar (multiselect atau select `multiple`). */
val ModuleField.isMulti: Boolean get() = type == "multiselect" || (type == "select" && multiple)
val ModuleField.isFile: Boolean get() = type == "file" || type == "image"
val ModuleField.isReadonly: Boolean get() = readonly || type == "readonly"
val ModuleField.isRepeater: Boolean get() = type == "repeater"
/** File/foto banyak sekaligus (`multiple`) — dikirim `key[i]`, file lama dihapus lewat `key__remove`. */
val ModuleField.isMultiFile: Boolean get() = isFile && multiple

private val EmailRegex = Regex("^[^@\\s]+@[^@\\s]+\\.[^@\\s]+$")
private val ColorRegex = Regex("^#([0-9a-fA-F]{6}|[0-9a-fA-F]{3}|[0-9a-fA-F]{8})$")

/**
 * Isian form/aksi modul (state Compose). Nilai tunggal disimpan sebagai teks: toggle "1"/"0",
 * uang = digit saja, tanggal "yyyy-MM-dd", tanggal-waktu "yyyy-MM-dd HH:mm", jam "HH:mm",
 * lokasi "lat,lng". Daftar di [multi], file yang baru dipilih (Uri) di [files].
 */
class FieldValues {
    val values = mutableStateMapOf<String, String>()
    val multi = mutableStateMapOf<String, List<String>>()
    val files = mutableStateMapOf<String, String>()
    /** URL file yang sudah tersimpan di server (pratinjau saat edit). */
    val existing = mutableStateMapOf<String, String>()
    /** Label opsi remote yang sudah dipilih: "key|value" → label. */
    val labels = mutableStateMapOf<String, String>()
    val errors = mutableStateMapOf<String, String>()
    /** Baris field `repeater` (tiap baris = isian sub-field sendiri). */
    val rows = mutableStateMapOf<String, SnapshotStateList<FieldValues>>()
    /** Field file `multiple`: file baru (Uri), file tersimpan yang masih dipakai, dan `value` file lama yang dihapus. */
    val newFiles = mutableStateMapOf<String, List<String>>()
    val storedFiles = mutableStateMapOf<String, List<StoredFile>>()
    val removedFiles = mutableStateMapOf<String, List<String>>()
    var dirty by mutableStateOf(false)
        private set
    /** Ada perubahan (termasuk di baris repeater). */
    val isDirty: Boolean get() = dirty || rows.values.any { l -> l.any { it.isDirty } }

    /** Isi nilai awal dari field form (`value`, atau `default` bila form tambah). */
    fun init(fields: List<ModuleField>, creating: Boolean) {
        values.clear(); multi.clear(); files.clear(); existing.clear(); labels.clear(); errors.clear(); rows.clear()
        newFiles.clear(); storedFiles.clear(); removedFiles.clear()
        fields.forEach { f ->
            val v = f.value?.takeUnless { it is JsonNull } ?: if (creating) f.default else null
            when {
                f.isRepeater -> {
                    val list = mutableStateListOf<FieldValues>()
                    (v as? JsonArray)?.forEach { e ->
                        val obj = e as? JsonObject ?: return@forEach
                        list += FieldValues().apply { init(f.fields.map { sf -> sf.copy(value = obj[sf.key] ?: JsonNull) }, creating = false) }
                    }
                    // Form baru: siapkan baris minimum (min, atau 1 bila wajib).
                    val need = maxOf(f.minNum?.toInt() ?: 0, if (f.required) 1 else 0)
                    while (creating && list.size < need) list += FieldValues().apply { init(f.fields, creating = true) }
                    rows[f.key] = list
                }
                f.isMulti -> multi[f.key] = when (v) {
                    is JsonArray -> v.map { it.asText() }.filter { it.isNotBlank() }
                    null, JsonNull -> emptyList()
                    else -> v.asText().split(',').map { it.trim() }.filter { it.isNotBlank() }
                }
                f.isMultiFile -> storedFiles[f.key] = v.storedFiles()
                f.isFile -> v.asText().takeIf { it.isNotBlank() }?.let { existing[f.key] = it }
                f.type == "toggle" -> values[f.key] = if (truthy(v)) "1" else "0"
                f.type == "location" -> values[f.key] = locationOf(v)?.let { "${it.first},${it.second}" } ?: ""
                f.type == "money" -> values[f.key] = v.asText().substringBefore('.').filter(Char::isDigit)
                f.type == "date" -> values[f.key] = v.asText().take(10)
                f.type == "datetime" -> values[f.key] = v.asText().replace('T', ' ').take(16)
                f.type == "time" -> values[f.key] = v.asText().take(5)
                f.type == "password" -> values[f.key] = ""
                f.type == "json" -> values[f.key] = when (v) { is JsonObject, is JsonArray -> v.toString(); else -> v.asText() }
                else -> values[f.key] = v.asText()
            }
            // Label pilihan remote dari `display` server (select tunggal).
            if (f.type == "select" && !f.isMulti && f.remote && !f.display.isNullOrBlank()) {
                values[f.key]?.takeIf { it.isNotBlank() }?.let { labels["${f.key}|$it"] = f.display }
            }
        }
        dirty = false
    }

    fun text(key: String): String = values[key].orEmpty()
    fun list(key: String): List<String> = multi[key].orEmpty()

    fun set(key: String, value: String) { values[key] = value; errors.remove(key); dirty = true }
    fun setList(key: String, value: List<String>) { multi[key] = value; errors.remove(key); dirty = true }
    fun setFile(key: String, uri: String?) {
        if (uri == null) files.remove(key) else files[key] = uri
        errors.remove(key); dirty = true
    }
    fun clearExisting(key: String) { existing.remove(key); dirty = true }

    fun newFilesOf(key: String): List<String> = newFiles[key].orEmpty()
    fun storedOf(key: String): List<StoredFile> = storedFiles[key].orEmpty()
    /** Jumlah file field `multiple` (tersimpan + baru). */
    fun fileCount(key: String): Int = storedOf(key).size + newFilesOf(key).size
    fun addFiles(key: String, uris: List<String>) {
        if (uris.isEmpty()) return
        newFiles[key] = (newFilesOf(key) + uris).distinct(); errors.remove(key); dirty = true
    }
    fun removeNewFile(key: String, uri: String) { newFiles[key] = newFilesOf(key) - uri; errors.remove(key); dirty = true }
    fun removeStored(key: String, file: StoredFile) {
        storedFiles[key] = storedOf(key).filterNot { it == file }
        removedFiles[key] = (removedFiles[key].orEmpty() + file.value).distinct()
        errors.remove(key); dirty = true
    }

    fun rowsOf(key: String): List<FieldValues> = rows[key].orEmpty()
    fun addRow(f: ModuleField) {
        rows.getOrPut(f.key) { mutableStateListOf() } += FieldValues().apply { init(f.fields, creating = true) }
        errors.remove(f.key); dirty = true
    }
    fun removeRow(key: String, index: Int) {
        rows[key]?.let { if (index in it.indices) it.removeAt(index) }
        errors.remove(key); dirty = true
    }

    /**
     * Error 422 server → field; key "items.0.desc" (repeater) diteruskan ke baris 0 field `desc`.
     */
    fun applyErrors(map: Map<String, String>) {
        map.forEach { (k, msg) ->
            val root = k.substringBefore('.')
            val rest = k.substringAfter('.', "")
            val idx = rest.substringBefore('.').toIntOrNull()
            val row = if (idx != null) rows[root]?.getOrNull(idx) else null
            if (row != null && rest.contains('.')) {
                row.errors[rest.substringAfter('.').substringBefore('.')] = msg
                errors.putIfAbsent(root, "Periksa item ke-${(idx ?: 0) + 1}: $msg")
            } else {
                errors[k] = msg
            }
        }
    }
    fun label(key: String, value: String): String? = labels["$key|$value"]
    fun rememberLabel(key: String, value: String, label: String) { labels["$key|$value"] = label }

    /** Nilai field untuk show_if (daftar → semua isinya). */
    private fun current(key: String): List<String> = multi[key] ?: listOf(values[key].orEmpty())

    /** Field tampil? (hidden & show_if). */
    fun visible(f: ModuleField, all: List<ModuleField>): Boolean {
        if (f.hidden) return false
        val c = f.showIf ?: return true
        val target = all.firstOrNull { it.key == c.field }
        // Field acuan yang sendiri tersembunyi → anggap kosong.
        val cur = if (target != null && !visible(target, all.filter { it.key != f.key })) listOf("") else current(c.field)
        val wanted: List<String> = when (val v = c.value) {
            is JsonArray -> v.map { norm(it) }
            else -> listOf(norm(v))
        }
        val filled = cur.any { it.isNotBlank() && it != "0" }
        return when (c.op.lowercase()) {
            "!=", "<>", "neq", "not", "not_in", "notin" -> cur.none { it in wanted }
            ">", "gt" -> num(cur) > num(wanted)
            ">=", "gte" -> num(cur) >= num(wanted)
            "<", "lt" -> num(cur) < num(wanted)
            "<=", "lte" -> num(cur) <= num(wanted)
            "filled", "not_empty", "notempty", "truthy" -> filled
            "empty", "blank", "falsy" -> !filled
            else -> cur.any { it in wanted }
        }
    }

    private fun norm(v: JsonElement): String = when {
        v is JsonPrimitive && !v.isString && (v.content == "true" || v.content == "false") -> if (v.content == "true") "1" else "0"
        else -> v.asText()
    }

    private fun num(l: List<String>) = l.firstOrNull()?.toDoubleOrNull() ?: 0.0

    /** Validasi klien; mengisi [errors]. True = lolos. */
    fun validate(fields: List<ModuleField>, editing: Boolean): Boolean {
        errors.clear()
        fields.forEach { f ->
            if (f.isReadonly || !visible(f, fields)) return@forEach
            val msg = check(f, editing)
            if (msg != null) errors[f.key] = msg
        }
        return errors.isEmpty()
    }

    private fun check(f: ModuleField, editing: Boolean): String? {
        val label = f.label.ifBlank { f.key }
        if (f.isMulti) {
            val n = list(f.key).size
            if (f.required && n == 0) return "Pilih minimal satu $label."
            f.minNum?.let { if (n in 1 until it.toInt()) return "Pilih minimal ${it.toInt()} $label." }
            f.maxNum?.let { if (n > it.toInt()) return "Pilih maksimal ${it.toInt()} $label." }
            return null
        }
        if (f.isMultiFile) {
            val n = fileCount(f.key)
            if (f.required && n == 0) return "$label wajib diunggah."
            f.maxNum?.let { if (n > it.toInt()) return "Maksimal ${it.toInt()} file." }
            return null
        }
        if (f.isFile) return if (f.required && files[f.key] == null && existing[f.key] == null) "$label wajib diunggah." else null
        if (f.isRepeater) {
            val list = rowsOf(f.key)
            if (f.required && list.isEmpty()) return "Tambahkan minimal satu $label."
            f.minNum?.let { if (list.size < it.toInt()) return "Minimal ${it.toInt()} $label." }
            f.maxNum?.let { if (list.size > it.toInt()) return "Maksimal ${it.toInt()} $label." }
            val bad = list.indexOfFirst { !it.validate(f.fields, editing) }
            return if (bad >= 0) "Periksa item ke-${bad + 1}." else null
        }
        if (f.type == "toggle") return null
        val v = text(f.key).trim()
        if (v.isEmpty()) {
            if (f.type == "password" && editing) return null
            return if (f.required) (if (f.type == "select" || f.type == "location") "$label wajib dipilih." else "$label wajib diisi.") else null
        }
        return when (f.type) {
            "email" -> if (!EmailRegex.matches(v)) "Format email tidak valid." else null
            "url" -> if (!v.startsWith("http://") && !v.startsWith("https://")) "Alamat harus diawali http:// atau https://." else null
            "phone" -> if (v.count(Char::isDigit) < 8 || v.any { !it.isDigit() && it !in "+- ()" }) "Nomor telepon tidak valid." else null
            "color" -> if (!ColorRegex.matches(v)) "Format warna harus #RRGGBB." else null
            "json" -> if (runCatching { AppJson.parseToJsonElement(v) }.isFailure) "Format JSON tidak valid." else null
            "number", "money" -> {
                val n = v.toDoubleOrNull() ?: return "$label harus berupa angka."
                val money = f.type == "money"
                f.minNum?.let { if (n < it) return "Minimal ${fmtNum(it, money)}." }
                f.maxNum?.let { if (n > it) return "Maksimal ${fmtNum(it, money)}." }
                null
            }
            "text", "textarea", "password" -> {
                f.minNum?.let { if (v.length < it) return "Minimal ${it.toInt()} karakter." }
                f.maxNum?.let { if (v.length > it) return "Maksimal ${it.toInt()} karakter." }
                null
            }
            "date" -> {
                val min = f.min?.asText()?.take(10)?.takeIf { it.length == 10 }
                val max = f.max?.asText()?.take(10)?.takeIf { it.length == 10 }
                when {
                    min != null && v < min -> "Tanggal paling awal ${id.pgt.staff.ui.components.Fmt.date(min)}."
                    max != null && v > max -> "Tanggal paling akhir ${id.pgt.staff.ui.components.Fmt.date(max)}."
                    else -> null
                }
            }
            "location" -> if (locationOf(JsonPrimitive(v)) == null) "Lokasi tidak valid." else null
            else -> null
        }
    }

    private fun fmtNum(v: Double, money: Boolean) =
        if (money) id.pgt.staff.ui.components.Fmt.money(v) else if (v % 1.0 == 0.0) v.toLong().toString() else v.toString()

    /**
     * Susun kiriman. Field readonly / tersembunyi tidak dikirim; password kosong saat edit = tidak diubah;
     * file hanya dikirim bila dipilih baru (gambar dikompres lewat [Files.prepareUpload]).
     */
    suspend fun payload(context: Context, fields: List<ModuleField>, editing: Boolean): ModulePayload {
        val parts = mutableListOf<Pair<String, String>>()
        val uploads = mutableMapOf<String, Pair<File, String?>>()
        val json = buildJsonObject {
            fields.forEach { f ->
                if (f.isReadonly || !visible(f, fields)) return@forEach
                val k = f.key
                when {
                    f.isRepeater -> {
                        // JSON: array objek; multipart: k[i][sub] (sub daftar → k[i][sub][]). File di repeater tidak didukung.
                        val arr = mutableListOf<JsonElement>()
                        rowsOf(k).forEachIndexed { i, row ->
                            val p = row.payload(context, f.fields, editing)
                            arr += p.json
                            p.parts.forEach { (name, v) ->
                                val base = name.substringBefore('[')
                                parts += "$k[$i][$base]${name.removePrefix(base)}" to v
                            }
                        }
                        put(k, JsonArray(arr))
                        if (arr.isEmpty()) parts += k to ""
                    }
                    f.isMulti -> {
                        val l = list(k)
                        put(k, buildJsonArray { l.forEach { add(JsonPrimitive(it)) } })
                        if (l.isEmpty()) parts += k to "" else l.forEach { parts += "$k[]" to it }
                    }
                    f.isMultiFile -> {
                        // Multipart key[i] (PHP: array key[]); file lama yang dihapus → key__remove.
                        newFilesOf(k).forEachIndexed { i, uri ->
                            val (file, mime) = Files.prepareUpload(context, Uri.parse(uri))
                            uploads["$k[$i]"] = file to mime
                        }
                        val removed = removedFiles[k].orEmpty()
                        if (removed.isNotEmpty()) {
                            put("${k}__remove", buildJsonArray { removed.forEach { add(JsonPrimitive(it)) } })
                            removed.forEach { parts += "${k}__remove[]" to it }
                        }
                    }
                    f.isFile -> files[k]?.let { uri ->
                        val (file, mime) = Files.prepareUpload(context, Uri.parse(uri))
                        uploads[k] = file to mime
                    }
                    f.type == "toggle" -> {
                        val on = text(k) == "1"
                        put(k, JsonPrimitive(on)); parts += k to if (on) "1" else "0"
                    }
                    f.type == "number" || f.type == "money" -> {
                        val raw = text(k).trim().let { if (f.type == "money") it.filter(Char::isDigit) else it }
                        val n: JsonElement = raw.toLongOrNull()?.let { JsonPrimitive(it) }
                            ?: raw.toDoubleOrNull()?.let { JsonPrimitive(it) } ?: JsonNull
                        put(k, n); parts += k to raw
                    }
                    f.type == "password" && text(k).isEmpty() && editing -> Unit
                    else -> {
                        val v = text(k).let { if (f.type == "textarea" || f.type == "json") it else it.trim() }
                        put(k, if (v.isEmpty()) JsonNull else JsonPrimitive(v)); parts += k to v
                    }
                }
            }
        }
        return ModulePayload(json, parts, uploads)
    }
}
