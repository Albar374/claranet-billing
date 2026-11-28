package id.pgt.pelanggan.ui.billing

import id.pgt.pelanggan.PelangganApp
import id.pgt.pelanggan.data.ApiException
import id.pgt.pelanggan.data.DataResponse
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

/** Endpoint tagihan, pembayaran & saldo (`/api/pelanggan/...`). Lihat billing/docs/api-aplikasi-pelanggan.md §3, §8, §13. */
object BillingApi {
    private val api get() = PelangganApp.instance.api

    // ── Tagihan ─────────────────────────────────────────────────────────────
    /** [status] null = semua, "unpaid" (unpaid+overdue), "paid". 10 per halaman. */
    suspend fun invoices(status: String? = null, page: Int = 1): InvoicePage =
        api.get("invoices", mapOf("status" to status, "page" to page))

    suspend fun invoice(id: Long): Invoice = api.get<DataResponse<Invoice>>("invoices/$id").data

    /** [method] = checkout | va | qris; [bankCode] wajib bila va. */
    suspend fun pay(id: Long, method: String, bankCode: String? = null): PayResponse =
        api.post("invoices/$id/pay", buildJsonObject {
            put("method", method)
            if (bankCode != null) put("bank_code", bankCode)
        })

    /** Status lokal di DB server (tanpa tanya gateway). */
    suspend fun paymentStatus(id: Long): PayStatus = api.get("invoices/$id/payment-status")

    /** Tanya DOKU (checkout/VA) lalu tandai lunas bila sudah dibayar. */
    suspend fun dokuSync(id: Long): PayStatus = api.post("invoices/$id/doku-sync")

    /** Tanya status QRIS SNAP; server menandai lunas bila sudah dibayar. */
    suspend fun qrisStatus(id: Long, partnerReferenceNo: String, referenceNo: String): PayStatus =
        api.post("invoices/$id/qris-status", buildJsonObject {
            put("partner_reference_no", partnerReferenceNo)
            put("reference_no", referenceNo)
        })

    /**
     * Instruksi transfer bank dengan kode unik (sejak 1.4.0). Jalur mengikuti endpoint tagihan aplikasi
     * (`invoices/{id}/transfer`); server yang memakai `tagihan/{id}/transfer` juga diterima.
     * Keduanya 404 / 403 (server lama) → dianggap fitur mati.
     */
    suspend fun bankTransfer(id: Long): BankTransferInfo = try {
        api.get("invoices/$id/transfer")
    } catch (e: ApiException) {
        when (e.code) {
            403 -> BankTransferInfo(enabled = false)
            404 -> try {
                api.get("tagihan/$id/transfer")
            } catch (e2: ApiException) {
                if (e2.code == 404 || e2.code == 403) BankTransferInfo(enabled = false) else throw e2
            }
            else -> throw e
        }
    }

    // ── Saldo ───────────────────────────────────────────────────────────────
    /** Halaman 1 juga menyinkronkan top up pending ke gateway. */
    suspend fun wallet(page: Int = 1): WalletResponse = api.get("saldo", mapOf("page" to page))

    suspend fun topup(amount: Long): TopupResponse = api.post("saldo/topup", buildJsonObject { put("amount", amount) })

    suspend fun payWithWallet(invoiceId: Long): WalletPayResponse = api.post("saldo/bayar/$invoiceId")

    /** Status bayar otomatis + tagihan berikut + 5 riwayat. Server lama → 404. */
    suspend fun autoPay(): AutoPayInfo = api.get("saldo/auto-bayar")

    suspend fun setAutoPay(enabled: Boolean): AutoPayToggleResponse =
        api.post("saldo/auto-bayar", buildJsonObject { put("enabled", enabled) })

    // ── Konfigurasi ─────────────────────────────────────────────────────────
    suspend fun appConfig(): BillingAppConfig = api.get("app-config")
}
