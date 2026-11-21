package id.pgt.staff.data

import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.booleanOrNull
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.doubleOrNull

// Halaman native (AppPage) — GET /api/staff/m/{key}/page. Kontrak: billing/docs/app-native-engine.md
// "Halaman native". Blok disimpan sebagai JsonObject dan dibaca lewat helper di bawah agar tipe/kunci
// baru dari server tidak membuat dekode gagal (blok tak dikenal cukup dilewati).

@Serializable
data class PageData(
    val key: String = "",
    val title: String = "",
    val icon: String? = null,
    val page: Boolean = true,
    /** Detik auto-refresh (null/0 = manual). */
    val refresh: Int? = null,
    val filters: List<ModuleField> = emptyList(),
    val actions: List<JsonElement> = emptyList(),
    val can: ModuleCan = ModuleCan(),
    val blocks: List<JsonElement> = emptyList(),
) {
    val blockObjects: List<JsonObject> get() = blocks.filterIsInstance<JsonObject>()

    val actionList: List<ModuleAction> by lazy {
        actions.mapNotNull { e ->
            (e as? JsonObject)?.let { runCatching { AppJson.decodeFromJsonElement(ModuleAction.serializer(), it) }.getOrNull() }
        }.filter { it.key.isNotBlank() }
    }
}

/** Tujuan klik (`link`): modul native (daftar/detail) atau halaman native lain. */
data class PageLink(val module: String? = null, val id: String? = null, val page: String? = null, val filters: Map<String, String> = emptyMap()) {
    companion object {
        fun of(e: JsonElement?): PageLink? {
            val o = e as? JsonObject ?: return null
            val l = PageLink(o.str("module"), o.str("id"), o.str("page"), o.strMap("f"))
            return if (l.module == null && l.page == null) null else l
        }
    }
}

fun JsonObject.str(key: String): String? = this[key].let { v ->
    when (v) {
        null, JsonNull -> null
        is JsonPrimitive -> v.asText().ifBlank { null }
        else -> v.asText().ifBlank { null }
    }
}

fun JsonObject.num(key: String): Double? = (this[key] as? JsonPrimitive)?.let { it.doubleOrNull ?: it.contentOrNull?.replace(",", ".")?.toDoubleOrNull() }
fun JsonObject.int(key: String): Int? = num(key)?.toInt()
fun JsonObject.bool(key: String): Boolean = (this[key] as? JsonPrimitive)?.let { it.booleanOrNull ?: (it.contentOrNull == "1") } ?: false
fun JsonObject.arr(key: String): List<JsonElement> = (this[key] as? JsonArray)?.toList().orEmpty()
fun JsonObject.objs(key: String): List<JsonObject> = arr(key).filterIsInstance<JsonObject>()
fun JsonObject.obj(key: String): JsonObject? = this[key] as? JsonObject

/** Objek `{k: v}` → peta teks (nilai kosong dibuang). */
fun JsonObject.strMap(key: String): Map<String, String> =
    obj(key)?.mapNotNull { (k, v) -> v.asText().takeIf { it.isNotBlank() }?.let { k to it } }?.toMap().orEmpty()

fun JsonElement?.toDoubleOrNull(): Double? = (this as? JsonPrimitive)?.let { it.doubleOrNull ?: it.contentOrNull?.toDoubleOrNull() }
