package id.pgt.pelanggan.data

import kotlinx.coroutines.CancellationException

/** Hasil panggilan API tanpa exception: tampilkan [Error.message] apa adanya ke pelanggan. */
sealed interface ApiResult<out T> {
    data class Success<T>(val data: T) : ApiResult<T>
    data class Error(val message: String, val code: Int = 0) : ApiResult<Nothing>
}

/** Bungkus panggilan suspend: ApiException/IO/parse → [ApiResult.Error] berbahasa Indonesia. */
suspend fun <T> safeCall(block: suspend () -> T): ApiResult<T> = try {
    ApiResult.Success(block())
} catch (e: CancellationException) {
    throw e
} catch (e: ApiException) {
    ApiResult.Error(e.message ?: "Terjadi kesalahan.", e.code)
} catch (e: Exception) {
    ApiResult.Error("Terjadi kesalahan tak terduga. Coba lagi.")
}

inline fun <T, R> ApiResult<T>.map(f: (T) -> R): ApiResult<R> = when (this) {
    is ApiResult.Success -> ApiResult.Success(f(data))
    is ApiResult.Error -> this
}

fun <T> ApiResult<T>.getOrNull(): T? = (this as? ApiResult.Success)?.data
