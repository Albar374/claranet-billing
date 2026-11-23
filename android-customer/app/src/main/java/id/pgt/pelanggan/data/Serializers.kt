package id.pgt.pelanggan.data

import kotlinx.serialization.KSerializer
import kotlinx.serialization.Serializable
import kotlinx.serialization.descriptors.PrimitiveKind
import kotlinx.serialization.descriptors.PrimitiveSerialDescriptor
import kotlinx.serialization.encoding.Decoder
import kotlinx.serialization.encoding.Encoder
import kotlinx.serialization.json.JsonDecoder
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.booleanOrNull
import kotlinx.serialization.json.contentOrNull

/**
 * Laravel kadang mengirim angka sebagai string ("150000.00", kolom decimal) atau sebaliknya.
 * Pakai tipe alias di bawah untuk field yang tipenya tidak pasti.
 */
object FlexDoubleSerializer : KSerializer<Double> {
    override val descriptor = PrimitiveSerialDescriptor("FlexDouble", PrimitiveKind.DOUBLE)
    override fun serialize(encoder: Encoder, value: Double) = encoder.encodeDouble(value)
    override fun deserialize(decoder: Decoder): Double {
        val el = (decoder as? JsonDecoder)?.decodeJsonElement() ?: return decoder.decodeDouble()
        val p = el as? JsonPrimitive ?: return 0.0
        if (p is JsonNull) return 0.0
        p.booleanOrNull?.let { if (!p.isString) return if (it) 1.0 else 0.0 }
        return p.contentOrNull?.replace(",", "")?.toDoubleOrNull() ?: 0.0
    }
}

object FlexStringSerializer : KSerializer<String> {
    override val descriptor = PrimitiveSerialDescriptor("FlexString", PrimitiveKind.STRING)
    override fun serialize(encoder: Encoder, value: String) = encoder.encodeString(value)
    override fun deserialize(decoder: Decoder): String {
        val el = (decoder as? JsonDecoder)?.decodeJsonElement() ?: return decoder.decodeString()
        return (el as? JsonPrimitive)?.takeIf { it !is JsonNull }?.contentOrNull ?: el.toString()
    }
}

object FlexLongSerializer : KSerializer<Long> {
    override val descriptor = PrimitiveSerialDescriptor("FlexLong", PrimitiveKind.LONG)
    override fun serialize(encoder: Encoder, value: Long) = encoder.encodeLong(value)
    override fun deserialize(decoder: Decoder): Long {
        val el = (decoder as? JsonDecoder)?.decodeJsonElement() ?: return decoder.decodeLong()
        val c = (el as? JsonPrimitive)?.takeIf { it !is JsonNull }?.contentOrNull ?: return 0
        return c.toLongOrNull() ?: c.toDoubleOrNull()?.toLong() ?: 0
    }
}

/** Angka uang/desimal yang bisa datang sebagai number atau string. */
typealias Money = @Serializable(with = FlexDoubleSerializer::class) Double
/** Nilai apa pun (angka/string) dibaca sebagai string. */
typealias FlexString = @Serializable(with = FlexStringSerializer::class) String
/** Bilangan bulat yang bisa datang sebagai number atau string. */
typealias FlexLong = @Serializable(with = FlexLongSerializer::class) Long
