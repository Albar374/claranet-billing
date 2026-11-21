package id.pgt.staff.data

import android.net.Uri
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.jsonObject
import java.io.File
import java.util.concurrent.ConcurrentHashMap

/**
 * Isi kiriman form/aksi modul. Dikirim JSON bila tanpa file, multipart bila ada file.
 * [json] = nilai bertipe (angka, bool, array) untuk JSON; [parts] = padanan teks untuk multipart.
 * [files]: key part → file; field `multiple` memakai `key[0]`, `key[1]`, … (PHP membacanya sebagai array `key[]`).
 */
data class ModulePayload(
    val json: JsonObject,
    val parts: List<Pair<String, String>>,
    val files: Map<String, Pair<File, String?>> = emptyMap(),
)

/** Error validasi 422 yang sudah dipetakan ke key field. */
class ModuleFormException(message: String, val errors: Map<String, String>) : Exception(message)

/** Klien endpoint mesin modul (`/api/staff/m`). Semua lewat [Api] → token & 401 tetap ditangani di sana. */
class ModuleApi(private val api: Api) {
    private fun seg(s: String) = Uri.encode(s)
    private fun base(module: String) = "staff/m/${seg(module)}"

    suspend fun modules(): ModuleIndex = AppJson.decodeFromString(ModuleIndex.serializer(), api.rawGet("staff/m"))

    /** Schema di-cache per proses; [force] = ambil ulang (layar daftar selalu memaksa agar hak akses segar). */
    suspend fun schema(module: String, force: Boolean = false): ModuleSchema {
        if (!force) schemaCache[module]?.let { return it }
        return AppJson.decodeFromString(ModuleSchema.serializer(), api.rawGet("${base(module)}/schema"))
            .also { schemaCache[module] = it }
    }

    suspend fun list(module: String, q: String?, page: Int, perPage: Int = 20, filters: Map<String, String> = emptyMap()): ModulePage {
        val query = buildMap<String, String?> {
            put("q", q); put("page", page.toString()); put("per_page", perPage.toString())
            filters.forEach { (k, v) -> put("f[$k]", v) }
        }
        // Filter daftar terakhir diteruskan ke detail (konteks mis. periode laporan).
        listFilters[module] = filters.toMap()
        return AppJson.decodeFromString(ModulePage.serializer(), api.rawGet(base(module), query))
    }

    /** Detail; [filters] default = filter daftar terakhir modul ini (dikirim sebagai `f[...]`). */
    suspend fun detail(module: String, id: String, filters: Map<String, String> = listFilters[module].orEmpty()): ModuleDetail =
        AppJson.decodeFromString(
            ModuleDetail.serializer(),
            api.rawGet("${base(module)}/${seg(id)}", filters.entries.associate { (k, v) -> "f[$k]" to v }),
        )

    /** Field form + nilai awal; [id] null = form tambah. */
    suspend fun form(module: String, id: String?): ModuleForm =
        AppJson.decodeFromString(ModuleForm.serializer(), api.rawGet(if (id == null) "${base(module)}/form" else "${base(module)}/${seg(id)}/form"))

    suspend fun options(module: String, field: String, q: String?): List<FieldOption> =
        AppJson.decodeFromString(ModuleOptions.serializer(), api.rawGet("${base(module)}/options/${seg(field)}", mapOf("q" to q))).data

    suspend fun create(module: String, payload: ModulePayload, fields: List<ModuleField>): ModuleResult =
        write("POST", base(module), payload, fields)

    suspend fun update(module: String, id: String, payload: ModulePayload, fields: List<ModuleField>): ModuleResult =
        write("PUT", "${base(module)}/${seg(id)}", payload, fields)

    suspend fun delete(module: String, id: String): ModuleResult = write("DELETE", "${base(module)}/${seg(id)}", null, emptyList())

    /** Aksi baris/detail; [id] null = aksi tanpa baris (`_`). */
    suspend fun action(module: String, id: String?, action: String, payload: ModulePayload?, fields: List<ModuleField>): ModuleResult =
        write("POST", "${base(module)}/${seg(id ?: "_")}/action/${seg(action)}", payload, fields)

    /** Halaman native (AppPage): blok dashboard/grafik/peta/konsol; [filters] dikirim sebagai `f[...]`. */
    suspend fun page(key: String, filters: Map<String, String> = emptyMap()): PageData =
        AppJson.decodeFromString(PageData.serializer(), api.rawGet("${base(key)}/page", filters.entries.associate { (k, v) -> "f[$k]" to v }))

    /**
     * Aksi unduh (`download: true`): GET `/{key}/{id|_}/download/{aksi}` dengan isian aksi sebagai query.
     * Berkas disimpan di [dir] (subfolder cache unik) dengan nama dari `Content-Disposition`.
     */
    suspend fun download(module: String, id: String?, action: String, params: List<Pair<String, String>>, dir: File): DownloadedFile =
        api.rawDownload("${base(module)}/${seg(id ?: "_")}/download/${seg(action)}", params, dir, "$module-$action")

    private suspend fun write(method: String, path: String, payload: ModulePayload?, fields: List<ModuleField>): ModuleResult {
        val body = try {
            when {
                payload == null -> api.rawSend(method, path, null)
                payload.files.isEmpty() -> api.rawSend(method, path, payload.json)
                // PHP tidak mengurai multipart pada PUT/PATCH → kirim POST + _method (method spoofing Laravel).
                method != "POST" -> api.rawMultipart("POST", path, payload.parts + ("_method" to method), payload.files)
                else -> api.rawMultipart("POST", path, payload.parts, payload.files)
            }
        } catch (e: ApiValidationException) {
            throw parseValidation(e, fields)
        }
        return runCatching { AppJson.decodeFromString(ModuleResult.serializer(), body) }.getOrDefault(ModuleResult())
    }

    /** `errors` server → key field (server bisa memakai nama input web atau `field.0` untuk array). */
    private fun parseValidation(e: ApiValidationException, fields: List<ModuleField>): ModuleFormException {
        val obj = runCatching { AppJson.parseToJsonElement(e.body).jsonObject }.getOrNull()
        val message = (obj?.get("message") as? JsonPrimitive)?.contentOrNull?.ifBlank { null } ?: e.message ?: "Data tidak valid."
        val errors = mutableMapOf<String, String>()
        (obj?.get("errors") as? JsonObject)?.forEach { (rawKey, v) ->
            val text = firstText(v) ?: return@forEach
            val root = rawKey.substringBefore('.').removeSuffix("[]")
            // Repeater: "items.0.desc" tetap per baris (key repeater + sisa path).
            val rep = fields.firstOrNull { it.type == "repeater" && (it.key == root || it.input == root) }
            if (rep != null && rawKey.contains('.')) {
                errors.putIfAbsent(rep.key + "." + rawKey.substringAfter('.'), text)
                return@forEach
            }
            val key = fields.firstOrNull { it.key == rawKey || it.input == rawKey }?.key
                ?: fields.firstOrNull { it.key == root || it.input == root }?.key
                ?: rawKey
            errors.putIfAbsent(key, text)
        }
        return ModuleFormException(message, errors)
    }

    private fun firstText(v: JsonElement): String? = when (v) {
        is JsonArray -> v.firstNotNullOfOrNull { firstText(it) }
        is JsonPrimitive -> v.contentOrNull
        else -> null
    }

    companion object {
        private val schemaCache = ConcurrentHashMap<String, ModuleSchema>()
        private val listFilters = ConcurrentHashMap<String, Map<String, String>>()
    }
}

/** Akses ringkas: `d.api.modules.list(...)`. */
val Api.modules: ModuleApi get() = ModuleApi(this)
