package id.pgt.staff.ui.engine

import android.content.Context
import android.widget.Toast
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.EditOff
import androidx.compose.material.icons.outlined.Save
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.Alignment
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.width
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.Edit
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import id.pgt.staff.ui.ds.TgShapes
import id.pgt.staff.ui.ds.TgTint
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.compose.foundation.ScrollState
import id.pgt.staff.data.ModuleApi
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.fillMaxWidth
import id.pgt.staff.ui.ds.TgAlertDialog
import id.pgt.staff.ui.ds.TgSeparator
import id.pgt.staff.ui.ds.TgSkeleton
import id.pgt.staff.ui.ds.TgSpace
import id.pgt.staff.ui.ds.TgTheme
import id.pgt.staff.data.ModuleField
import id.pgt.staff.data.ModuleFormException
import id.pgt.staff.data.ModuleResult
import id.pgt.staff.data.modules
import id.pgt.staff.deps
import id.pgt.staff.ui.components.BackTopBar
import id.pgt.staff.ui.components.Banner
import id.pgt.staff.ui.components.EmptyState
import id.pgt.staff.ui.components.ErrorState
import id.pgt.staff.ui.components.LoadingSkeleton
import id.pgt.staff.ui.components.PrimaryButton
import id.pgt.staff.ui.components.Tone
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.async
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.launch

/** State tampilan form modul (dibaca [ModuleFormContent]); diimplementasi [ModuleFormViewModel] & data pratinjau. */
interface ModuleFormState {
    val values: FieldValues
    val fields: List<ModuleField>
    val title: String
    val loading: Boolean
    val loadError: String?
    val unavailable: Boolean
    val sending: Boolean
    val error: String?
    val editing: Boolean
    fun load()
    fun submit(context: Context)
}

/** State form modul (tambah / ubah). Isian bertahan saat rotasi layar. */
class ModuleFormViewModel(private val api: ModuleApi, private val module: String, private val id: String?) : ViewModel(), ModuleFormState {
    override val values = FieldValues()
    override var fields by mutableStateOf<List<ModuleField>>(emptyList())
        private set
    override var title by mutableStateOf("")
        private set
    override var loading by mutableStateOf(true)
        private set
    override var loadError by mutableStateOf<String?>(null)
        private set
    /** Modul tidak punya form (routes store/update null) atau user tidak berhak. */
    override var unavailable by mutableStateOf(false)
        private set
    override var sending by mutableStateOf(false)
        private set
    override var error by mutableStateOf<String?>(null)
    var saved by mutableStateOf<ModuleResult?>(null)
        private set

    override val editing: Boolean get() = id != null

    /** Tandai hasil simpan sudah ditangani layar (cegah onSaved dua kali setelah rotasi). */
    fun consumeSaved() { saved = null }

    init { load() }

    override fun load() {
        loading = true; loadError = null
        viewModelScope.launch {
            try {
                coroutineScope {
                    val schema = async { api.schema(module) }
                    val form = async { api.form(module, id) }
                    val s = schema.await()
                    title = s.title
                    fields = form.await().fields.ifEmpty { s.form?.fields.orEmpty() }
                    unavailable = fields.isEmpty()
                }
                values.init(fields, creating = id == null)
            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                loadError = e.message ?: "Gagal memuat form."
            } finally { loading = false }
        }
    }

    override fun submit(context: Context) {
        if (sending) return
        error = null
        if (!values.validate(fields, editing)) {
            error = "Periksa kembali isian yang ditandai."
            return
        }
        sending = true
        viewModelScope.launch {
            try {
                val payload = values.payload(context, fields, editing)
                saved = if (id == null) api.create(module, payload, fields) else api.update(module, id, payload, fields)
            } catch (e: CancellationException) {
                throw e
            } catch (e: ModuleFormException) {
                values.applyErrors(e.errors)
                // Error untuk key yang tidak ada di form tetap tampil di banner (key repeater "items.0.x" milik form).
                val orphan = e.errors.filterKeys { k -> fields.none { it.key == k || (it.type == "repeater" && k.startsWith(it.key + ".")) } }.values.firstOrNull()
                error = orphan ?: e.message ?: "Periksa kembali isian yang ditandai."
            } catch (e: Exception) {
                error = e.message ?: "Gagal menyimpan."
            } finally { sending = false }
        }
    }
}

@Composable
fun ModuleFormScreen(module: String, id: String?, onBack: () -> Unit, onSaved: (id: String?) -> Unit) {
    val d = deps()
    val context = LocalContext.current
    val vm: ModuleFormViewModel = viewModel(key = "module-form-$module-${id ?: "new"}") { ModuleFormViewModel(d.api.modules, module, id) }
    var confirmDiscard by remember { mutableStateOf(false) }
    val scroll = rememberScrollState()

    val dirty = vm.values.isDirty && !vm.sending
    BackHandler(enabled = dirty) { confirmDiscard = true }
    val back = { if (dirty) confirmDiscard = true else onBack() }

    LaunchedEffect(vm.saved) {
        val res = vm.saved ?: return@LaunchedEffect
        vm.consumeSaved()
        Toast.makeText(context, res.message?.ifBlank { null } ?: if (vm.editing) "Perubahan disimpan." else "Data ditambahkan.", Toast.LENGTH_SHORT).show()
        onSaved(res.idText ?: id)
    }
    // Gulir ke atas saat ada error agar banner terlihat.
    LaunchedEffect(vm.error) { if (vm.error != null) scroll.animateScrollTo(0) }

    ModuleFormContent(vm, module, scroll, onBack = back, onSubmit = { vm.submit(context.applicationContext) })

    if (confirmDiscard) DiscardDialog(onDiscard = { confirmDiscard = false; onBack() }, onDismiss = { confirmDiscard = false })
}

/** Tampilan form modul: top bar, banner error, field sesuai schema, tombol Simpan di bawah. */
@Composable
internal fun ModuleFormContent(state: ModuleFormState, module: String, scroll: ScrollState, onBack: () -> Unit, onSubmit: () -> Unit) {
    val vm = state
    val heading = when {
        vm.title.isBlank() -> if (vm.editing) "Ubah data" else "Tambah data"
        vm.editing -> "Ubah ${vm.title.lowercase()}"
        else -> "Tambah ${vm.title.lowercase()}"
    }

    val c = TgTheme.colors
    Scaffold(
        containerColor = c.page,
        topBar = { BackTopBar(heading, onBack) },
        bottomBar = {
            if (!vm.loading && vm.loadError == null && !vm.unavailable) {
                Column(Modifier.fillMaxWidth().background(c.page)) {
                    TgSeparator()
                    Column(Modifier.navigationBarsPadding().imePadding().padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3)) {
                        PrimaryButton("Simpan", onSubmit, loading = vm.sending, icon = Icons.Outlined.Save)
                    }
                }
            }
        },
    ) { pad ->
        when {
            vm.loading -> Column(
                Modifier.padding(pad).padding(TgSpace.screenEdge),
                verticalArrangement = Arrangement.spacedBy(TgSpace.s4),
            ) {
                repeat(5) {
                    Column(verticalArrangement = Arrangement.spacedBy(TgSpace.s1_5)) {
                        TgSkeleton(Modifier.fillMaxWidth(0.35f), 14.dp)
                        TgSkeleton(Modifier.fillMaxWidth(), 44.dp)
                    }
                }
            }
            vm.loadError != null -> Box(Modifier.fillMaxSize().padding(pad).verticalScroll(rememberScrollState())) {
                ErrorState(vm.loadError!!, onRetry = { vm.load() })
            }
            vm.unavailable -> Box(Modifier.fillMaxSize().padding(pad)) {
                EmptyState("Form tidak tersedia", "Data ini belum bisa diubah dari aplikasi. Gunakan versi web.", icon = Icons.Outlined.EditOff)
            }
            else -> Column(
                Modifier.fillMaxSize().padding(pad).verticalScroll(scroll).padding(horizontal = TgSpace.screenEdge, vertical = TgSpace.s3),
                verticalArrangement = Arrangement.spacedBy(TgSpace.s4),
            ) {
                FormIntro(vm)
                vm.error?.let { Banner(it, Tone.Danger) }
                val all = vm.fields
                all.forEach { f ->
                    if (vm.values.visible(f, all)) FieldInput(f, vm.values, module, enabled = !vm.sending)
                }
            }
        }
    }
}

/** Kepala form: avatar bergradien (tambah/ubah) + nama data + petunjuk isian wajib (copy singkat). */
@Composable
private fun FormIntro(vm: ModuleFormState) {
    val c = TgTheme.colors
    val anyRequired = vm.fields.any { it.required && !it.isReadonly }
    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(bottom = TgSpace.s1)) {
        GradientAvatar(
            null, if (vm.editing) TgTint.Orange else TgTint.Blue, size = 48.dp,
            icon = if (vm.editing) Icons.Outlined.Edit else Icons.Outlined.Add, shape = TgShapes.r5,
        )
        Spacer(Modifier.width(TgSpace.s3))
        Column(Modifier.weight(1f)) {
            Text(
                vm.title.ifBlank { "Data" }, style = TgTheme.type.heading(6), color = c.color,
                modifier = Modifier.semantics { heading() },
            )
            Text(
                when {
                    anyRequired -> "Isian bertanda * wajib diisi."
                    vm.editing -> "Ubah isian lalu simpan."
                    else -> "Lengkapi isian lalu simpan."
                },
                style = TgTheme.type.body(3), color = c.colorMuted,
            )
        }
    }
}

/** Konfirmasi buang perubahan form yang belum disimpan. */
@Composable
internal fun DiscardDialog(onDiscard: () -> Unit, onDismiss: () -> Unit) {
    TgAlertDialog(
        title = "Buang perubahan?",
        onDismiss = onDismiss,
        confirmText = "Buang",
        onConfirm = onDiscard,
        description = "Isian yang sudah Anda ubah akan hilang.",
        dismissText = "Lanjut mengisi",
        destructive = true,
    )
}
