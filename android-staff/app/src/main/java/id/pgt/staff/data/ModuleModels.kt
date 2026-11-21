package id.pgt.staff.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.booleanOrNull
import kotlinx.serialization.json.contentOrNull

// Model mesin modul native (/api/staff/m) — kontrak: billing/docs/app-native-engine.md.
// Semua field punya default; nilai yang bentuknya bisa berubah (id angka/teks, value apa saja)
// disimpan sebagai JsonElement lalu dibaca lewat helper di bawah.

/** Validasi 422 dari endpoint tulis modul; [body] = JSON mentah `{message, errors}`. */
class ApiValidationException(message: String, val body: String) : Exception(message)

@Serializable
data class ModuleCan(
    val view: Boolean = true,
    val create: Boolean = false,
    val edit: Boolean = false,
    val delete: Boolean = false,
)

@Serializable
data class ModuleSummary(
    val key: String = "",
    val title: String = "",
    val icon: String? = null,
    @SerialName("menu_routes") val menuRoutes: List<String> = emptyList(),
    /** Halaman native (AppPage) → buka PageScreen, bukan daftar. */
    val page: Boolean = false,
    val can: ModuleCan = ModuleCan(),
)

@Serializable
data class ModuleIndex(val modules: List<ModuleSummary> = emptyList())

@Serializable
data class FieldOption(val value: JsonElement = JsonNull, val label: String = "") {
    val key: String get() = value.asText()
}

@Serializable
data class ShowIf(val field: String = "", val op: String = "=", val value: JsonElement = JsonNull)

/** Satu field (schema list/detail/form, filter, input aksi). `value`/`display` hanya di detail & form. */
@Serializable
data class ModuleField(
    val key: String = "",
    val label: String = "",
    val type: String = "text",
    val required: Boolean = false,
    val readonly: Boolean = false,
    val help: String? = null,
    val placeholder: String? = null,
    /** `[{value,label}]`; juga diterima objek `{value: label}` (array asosiatif PHP). */
    @SerialName("options") val optionsRaw: JsonElement? = null,
    val remote: Boolean = false,
    val multiple: Boolean = false,
    val min: JsonElement? = null,
    val max: JsonElement? = null,
    @SerialName("show_if") val showIf: ShowIf? = null,
    val input: String? = null,
    val value: JsonElement? = null,
    val display: String? = null,
    val default: JsonElement? = null,
    val hidden: Boolean = false,
    /** Sub-field tipe `repeater` (nilai = array objek `{sub_key: nilai}`). */
    val fields: List<ModuleField> = emptyList(),
    /** File/foto `multiple`: file lama boleh dihapus (dikirim `<key>__remove`). */
    val removable: Boolean = false,
) {
    val options: List<FieldOption> by lazy { parseOptions(optionsRaw) }
    val minNum: Double? get() = min?.asText()?.toDoubleOrNull()
    val maxNum: Double? get() = max?.asText()?.toDoubleOrNull()
}

@Serializable
data class ModuleBadge(val label: String = "", val tone: String? = null)

@Serializable
data class ModuleAction(
    val key: String = "",
    val label: String = "",
    val icon: String? = null,
    val tone: String? = null,
    /** true / teks konfirmasi / null. */
    val confirm: JsonElement? = null,
    /** "row" (detail) | "global" (daftar, tanpa baris). */
    val scope: String? = null,
    val fields: List<ModuleField> = emptyList(),
    /** Aksi unduh berkas: GET `/{key}/{id|_}/download/{aksi}` (bukan POST aksi). */
    val download: Boolean = false,
) {
    val isGlobal: Boolean get() = scope == "global"

    /** Teks konfirmasi bila aksi perlu dikonfirmasi; null = langsung jalan. */
    val confirmText: String? get() = when (val c = confirm) {
        null, JsonNull -> null
        is JsonPrimitive -> when {
            c.booleanOrNull == true -> "Lanjutkan ${label.lowercase()}?"
            c.booleanOrNull == false -> null
            c.isString && c.content.isNotBlank() -> c.content
            else -> null
        }
        else -> "Lanjutkan ${label.lowercase()}?"
    }
}

@Serializable
data class ModuleListSpec(
    val fields: List<ModuleField> = emptyList(),
    val filters: List<ModuleField> = emptyList(),
    /** bool atau daftar kolom — keduanya berarti pencarian aktif bila tidak kosong/false. */
    val searchable: JsonElement? = null,
    val sort: JsonElement? = null,
) {
    val canSearch: Boolean get() = when (val s = searchable) {
        null, JsonNull -> false
        is JsonPrimitive -> s.booleanOrNull ?: s.content.isNotBlank()
        is JsonArray -> s.isNotEmpty()
        is JsonObject -> s.isNotEmpty()
    }
}

@Serializable
data class ModuleFieldsSpec(val fields: List<ModuleField> = emptyList())

@Serializable
data class ModuleSchema(
    val key: String = "",
    val title: String = "",
    val icon: String? = null,
    val list: ModuleListSpec = ModuleListSpec(),
    val detail: ModuleFieldsSpec = ModuleFieldsSpec(),
    val form: ModuleFieldsSpec? = null,
    @SerialName("actions") val actionsRaw: JsonElement? = null,
    val can: ModuleCan = ModuleCan(),
    /** Modul bersaudara dalam satu item menu (`[{key,label}]`); tampil sebagai tab bila >= 2. */
    @SerialName("tabs") val tabsRaw: JsonElement? = null,
) {
    val tabs: List<ModuleTab> by lazy {
        (tabsRaw as? JsonArray)?.mapNotNull { e -> (e as? JsonObject)?.let { decodeOrNull(ModuleTab.serializer(), it) } }
            ?.filter { it.key.isNotBlank() }.orEmpty()
    }

    /** Definisi aksi; array atau objek `{key: {...}}`. */
    val actions: List<ModuleAction> by lazy {
        when (val a = actionsRaw) {
            is JsonArray -> a.mapNotNull { e -> (e as? JsonObject)?.let { decodeOrNull(ModuleAction.serializer(), it) } }
            is JsonObject -> a.mapNotNull { (k, e) ->
                (e as? JsonObject)?.let { decodeOrNull(ModuleAction.serializer(), it) }?.let { if (it.key.isBlank()) it.copy(key = k) else it }
            }
            else -> emptyList()
        }
    }
}

@Serializable
data class ModuleRow(
    val id: JsonElement = JsonNull,
    val title: String = "",
    val subtitle: String? = null,
    val badge: ModuleBadge? = null,
    val meta: String? = null,
    val avatar: String? = null,
) {
    val idText: String get() = id.asText()
}

@Serializable
data class ModuleMeta(
    val page: Int = 1,
    @SerialName("per_page") val perPage: Int = 20,
    val total: Int = 0,
    @SerialName("last_page") val lastPage: Int = 1,
)

@Serializable
data class ModuleTab(val key: String = "", val label: String = "")

/** Satu angka ringkasan di atas daftar (`summary[]`). */
@Serializable
data class ModuleMetric(val label: String = "", val value: JsonElement? = null, val display: String? = null, val tone: String? = null) {
    val text: String get() = display?.ifBlank { null } ?: value.asText().ifBlank { "-" }
}

@Serializable
data class ModulePage(
    val data: List<ModuleRow> = emptyList(),
    val meta: ModuleMeta = ModuleMeta(),
    /** Opsional: `[{label,value,display,tone?}]` (array; bentuk lain diabaikan). */
    @SerialName("summary") val summaryRaw: JsonElement? = null,
) {
    val summary: List<ModuleMetric> by lazy {
        (summaryRaw as? JsonArray)?.mapNotNull { e -> (e as? JsonObject)?.let { decodeOrNull(ModuleMetric.serializer(), it) } }.orEmpty()
    }
}

/** Section detail: `fields` berisi key (teks) atau objek field lengkap. */
@Serializable
data class ModuleSection(val title: String? = null, val fields: List<JsonElement> = emptyList())

@Serializable
data class ModuleDetail(
    val id: JsonElement = JsonNull,
    val title: String = "",
    val subtitle: String? = null,
    val badge: ModuleBadge? = null,
    val fields: List<ModuleField> = emptyList(),
    @SerialName("sections") val sectionsRaw: JsonElement? = null,
    /** Key aksi yang boleh dijalankan (atau objek aksi lengkap). */
    @SerialName("actions") val actionsRaw: JsonElement? = null,
    /** Definisi aksi lengkap per baris (label bisa bergantung data). */
    @SerialName("action_items") val actionItems: List<ModuleAction>? = null,
    val can: ModuleCan? = null,
) {
    /** Section: array `[{title, fields}]` atau objek `{judul: [key...]}`. */
    val sections: List<ModuleSection> by lazy {
        when (val s = sectionsRaw) {
            is JsonArray -> s.mapNotNull { e -> (e as? JsonObject)?.let { decodeOrNull(ModuleSection.serializer(), it) } }
            is JsonObject -> s.map { (title, e) ->
                when (e) {
                    is JsonArray -> ModuleSection(title, e.toList())
                    is JsonObject -> decodeOrNull(ModuleSection.serializer(), e)?.let { if (it.title == null) it.copy(title = title) else it } ?: ModuleSection(title)
                    else -> ModuleSection(title)
                }
            }
            else -> emptyList()
        }
    }

    /** Array key/objek; objek `{key: true}` → key yang bernilai true. */
    val actions: List<JsonElement> by lazy {
        when (val a = actionsRaw) {
            is JsonArray -> a.toList()
            is JsonObject -> a.mapNotNull { (k, v) ->
                when {
                    v is JsonObject -> v
                    v is JsonPrimitive && (v.booleanOrNull == false) -> null
                    else -> JsonPrimitive(k)
                }
            }
            else -> emptyList()
        }
    }

    val idText: String get() = id.asText()
}

@Serializable
data class ModuleForm(val fields: List<ModuleField> = emptyList())

@Serializable
data class ModuleOptions(@SerialName("data") val raw: JsonElement? = null) {
    val data: List<FieldOption> by lazy { parseOptions(raw) }
}

@Serializable
data class ModuleResult(val message: String? = null, val id: JsonElement? = null) {
    val idText: String? get() = id?.asText()?.ifBlank { null }
}

private fun <T> decodeOrNull(ser: kotlinx.serialization.KSerializer<T>, e: JsonElement): T? =
    runCatching { AppJson.decodeFromJsonElement(ser, e) }.getOrNull()

/** Opsi dari `[{value,label}]`, `["a","b"]`, atau `{value: label}`. */
fun parseOptions(raw: JsonElement?): List<FieldOption> = when (raw) {
    is JsonArray -> raw.mapNotNull { e ->
        when (e) {
            is JsonObject -> decodeOrNull(FieldOption.serializer(), e)?.let { o ->
                // Server bisa memakai {id,name} / {key,text}.
                if (o.label.isBlank()) FieldOption(e["value"] ?: e["id"] ?: e["key"] ?: JsonNull, (e["label"] ?: e["name"] ?: e["text"]).asText().ifBlank { (e["value"] ?: e["id"]).asText() })
                else o
            }
            is JsonPrimitive -> if (e is JsonNull) null else FieldOption(e, e.asText())
            else -> null
        }
    }
    is JsonObject -> raw.map { (k, v) -> FieldOption(JsonPrimitive(k), v.asText()) }
    else -> emptyList()
}

/** Satu file tersimpan pada field file/foto `multiple`: `{url, value, name?}` atau URL teks. */
data class StoredFile(val url: String, val value: String, val name: String? = null)

/** Nilai field file `multiple` → daftar file tersimpan (item kosong dibuang). */
fun JsonElement?.storedFiles(): List<StoredFile> = when (this) {
    is JsonArray -> mapNotNull { e ->
        when (e) {
            is JsonObject -> e["url"].asText().takeIf { it.isNotBlank() }?.let { u ->
                StoredFile(u, e["value"].asText().ifBlank { u }, e["name"].asText().ifBlank { null })
            }
            is JsonPrimitive -> e.asText().takeIf { it.isNotBlank() }?.let { StoredFile(it, it) }
            else -> null
        }
    }
    is JsonObject -> listOf(this).let { JsonArray(it).storedFiles() }
    is JsonPrimitive -> asText().takeIf { it.isNotBlank() }?.let { listOf(StoredFile(it, it)) }.orEmpty()
    else -> emptyList()
}

/** JsonElement → teks polos ("" untuk null; angka bulat tanpa ".0"). */
fun JsonElement?.asText(): String = when (this) {
    null, JsonNull -> ""
    is JsonPrimitive -> {
        val c = contentOrNull.orEmpty()
        if (!isString && c.endsWith(".0")) c.dropLast(2) else c
    }
    is JsonArray -> joinToString(",") { it.asText() }
    is JsonObject -> toString()
}
