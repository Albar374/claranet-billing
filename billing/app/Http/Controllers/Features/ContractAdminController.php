<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Models\ContractTemplate;
use App\Models\Customer;
use App\Models\CustomerContract;
use App\Models\Setting;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Contract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Admin: Kontrak Digital — daftar kontrak, buat & kirim, kirim ulang, batalkan, PDF, pengaturan,
 * dan manajemen template. Permission: contracts.index (lihat), aksi tulis contracts.manage
 * (atau contracts.index.edit); template: contracts.templates (+ .edit untuk menulis).
 */
class ContractAdminController extends Controller
{
    private function can(string ...$perms): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        foreach ($perms as $p) {
            if ($ctx->canAccessPermission($u, $p)) return true;
        }
        return false;
    }

    private function canManage(): bool
    {
        return $this->can('contracts.manage', 'contracts.index.edit');
    }

    private function canManageTemplates(): bool
    {
        return $this->can('contracts.templates.edit', 'contracts.manage');
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki akses mengelola Kontrak Digital.');
    }

    private function authorizeTemplates(): void
    {
        abort_unless($this->canManageTemplates(), 403, 'Anda tidak memiliki akses mengelola template kontrak.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Kontrak Digital belum ada. Jalankan php artisan migrate.');
    }

    // ── Daftar kontrak ───────────────────────────────────────────────────────

    public function index(Request $request)
    {
        if (!Contract::ready()) return $this->notReady();

        $status = (string) $request->input('status', 'all');
        $contracts = $this->filtered($request)->with(['customer:id,name,customer_id,whatsapp', 'creator:id,name'])
            ->paginate(25)->withQueryString();

        $counts = CustomerContract::select('status', DB::raw('COUNT(*) as n'))->groupBy('status')->pluck('n', 'status');
        $summary = [
            'total'        => (int) $counts->sum(),
            'sent'         => (int) ($counts['sent'] ?? 0) + (int) ($counts['draft'] ?? 0),
            'signed'       => (int) ($counts['signed'] ?? 0),
            'void'         => (int) ($counts['void'] ?? 0),
            'signed_month' => CustomerContract::where('status', 'signed')->where('signed_at', '>=', now()->startOfMonth())->count(),
        ];
        $settings = [
            'contract_enabled'   => Contract::enabled(),
            'contract_auto_send' => Contract::autoSend(),
            'contract_wa_sign_message'   => (string) setting('contract_wa_sign_message', ''),
            'contract_wa_signed_message' => (string) setting('contract_wa_signed_message', ''),
        ];
        $templates = ContractTemplate::active()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'is_default']);
        $canManage = $this->canManage();

        return view('features.contract.admin.index', compact('contracts', 'summary', 'settings', 'status', 'canManage', 'templates'));
    }

    /** Filter daftar kontrak dari query string (status, search) — dipakai halaman & ekspor. */
    private function filtered(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $status = (string) $request->input('status', 'all');
        $q = CustomerContract::query()->latest('id');
        if (array_key_exists($status, CustomerContract::STATUSES)) $q->where('status', $status);
        if ($s = trim((string) $request->input('search'))) {
            $q->where(function ($w) use ($s) {
                $w->where('number', 'like', "%{$s}%")
                  ->orWhere('customer_name', 'like', "%{$s}%")
                  ->orWhere('customer_code', 'like', "%{$s}%")
                  ->orWhereIn('customer_id', Customer::where(fn ($c) => $c->where('name', 'like', "%{$s}%")
                      ->orWhere('customer_id', 'like', "%{$s}%")->orWhere('whatsapp', 'like', "%{$s}%"))->pluck('id'));
            });
        }
        return $q;
    }

    /** Ekspor Excel daftar kontrak & status sesuai filter halaman (maks. 50.000 baris). */
    public function export(Request $request)
    {
        if (!Contract::ready()) return $this->notReady();
        @set_time_limit(300);
        $headings = ['Nomor', 'ID Pelanggan', 'Nama Pelanggan', 'WhatsApp', 'Template', 'Status', 'Dibuat', 'Dikirim',
            'Ditandatangani', 'Nama Penanda Tangan', 'IP Tanda Tangan', 'Hash Dokumen', 'Dibuat oleh', 'Alasan Batal'];
        $rows = [];
        $this->filtered($request)
            ->with(['customer:id,name,customer_id,whatsapp', 'creator:id,name', 'template:id,name'])
            ->limit(50000)->get()
            ->each(function (CustomerContract $k) use (&$rows) {
                $rows[] = [
                    $k->number, $k->customerCode(), $k->customerName(), $k->customer?->whatsapp, $k->template?->name,
                    $k->statusLabel(), $k->created_at?->format('Y-m-d H:i'), $k->sent_at?->format('Y-m-d H:i'),
                    $k->signed_at?->format('Y-m-d H:i'), $k->signer_name, $k->signed_ip, $k->document_hash,
                    $k->creator?->name, $k->voided_reason,
                ];
            });
        return Excel::download(new RowsExport('Kontrak Digital', $headings, $rows), 'kontrak-digital-' . now()->format('Ymd-His') . '.xlsx');
    }

    /** Cari pelanggan (AJAX) untuk form buat kontrak. */
    public function search(Request $request)
    {
        $s = trim((string) $request->input('q'));
        if (mb_strlen($s) < 2) return response()->json([]);
        $rows = Customer::where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                ->orWhere('customer_id', 'like', "%{$s}%")
                ->orWhere('whatsapp', 'like', "%{$s}%"))
            ->orderBy('name')->limit(15)->get(['id', 'name', 'customer_id', 'status']);
        return response()->json($rows->map(fn ($c) => [
            'id'    => $c->id,
            'label' => "{$c->name} ({$c->customer_id})" . ($c->status !== 'active' ? ' — ' . $c->status : ''),
        ]));
    }

    /** Buat & kirim kontrak untuk pelanggan (idempoten: kontrak aktif → kirim ulang). */
    public function store(Request $request)
    {
        $this->authorizeManage();
        if (!Contract::ready()) return $this->notReady();
        $data = $request->validate([
            'customer_id' => 'required|integer',
            'template_id' => 'nullable|integer',
            'send_wa'     => 'nullable|boolean',
        ]);
        $customer = Customer::find($data['customer_id']);
        if (!$customer) return back()->with('error', 'Pelanggan tidak ditemukan.');
        $template = !empty($data['template_id']) ? ContractTemplate::active()->find($data['template_id']) : null;

        $before = Contract::forCustomer($customer);
        $sendWa = $request->has('send_wa') ? $request->boolean('send_wa') : true;
        try {
            $k = Contract::createAndSend($customer, auth()->id(), $sendWa, $template);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($before && $before->id === $k->id) {
            $msg = $k->isSigned()
                ? "Pelanggan {$customer->name} sudah menandatangani kontrak {$k->number}. Batalkan dulu bila ingin membuat kontrak baru."
                : "Kontrak {$k->number} untuk {$customer->name} sudah ada" . ($sendWa ? ' — link tanda tangan dikirim ulang.' : '.');
        } else {
            $msg = "Kontrak {$k->number} dibuat untuk {$customer->name}" . ($sendWa ? ' dan link tanda tangan dikirim via WhatsApp.' : '.');
        }
        return back()->with('success', $msg)->with('contract_link', Contract::signUrl($k));
    }

    public function resend(CustomerContract $contract)
    {
        $this->authorizeManage();
        if (!$contract->isSignable()) return back()->with('error', 'Kontrak ini tidak dapat dikirim ulang (' . $contract->statusLabel() . ').');
        if ($contract->status === 'draft') $contract->update(['status' => 'sent']);
        $ok = Contract::sendSignRequest($contract);
        return back()->with($ok ? 'success' : 'error', $ok
            ? "Link tanda tangan kontrak {$contract->number} dikirim ulang via WhatsApp."
            : 'WhatsApp gagal/tidak aktif atau nomor pelanggan kosong. Salin link dan kirim manual.')
            ->with('contract_link', Contract::signUrl($contract));
    }

    public function void(Request $request, CustomerContract $contract)
    {
        $this->authorizeManage();
        $data = $request->validate(['reason' => 'required|string|max:490']);
        try {
            Contract::void($contract, $data['reason']);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        return back()->with('success', "Kontrak {$contract->number} dibatalkan.");
    }

    public function pdf(CustomerContract $contract)
    {
        if (!$contract->isSigned()) return back()->with('error', 'PDF tersedia setelah kontrak ditandatangani.');
        try {
            $path = Contract::ensurePdf($contract);
        } catch (\Throwable $e) {
            Log::error('[Contract] PDF admin gagal: ' . $e->getMessage());
            return back()->with('error', 'PDF kontrak gagal dibuat: ' . $e->getMessage());
        }
        $disk = Storage::disk(Contract::DISK);
        return request()->boolean('download')
            ? $disk->download($path, Contract::pdfFileName($contract), ['Content-Type' => 'application/pdf'])
            : response($disk->get($path), 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . Contract::pdfFileName($contract) . '"',
            ]);
    }

    /** Gambar tanda tangan (disk privat) untuk admin. */
    public function signature(CustomerContract $contract)
    {
        $disk = Storage::disk(Contract::DISK);
        abort_unless($contract->signature_path && $disk->exists($contract->signature_path), 404);
        return response($disk->get($contract->signature_path), 200, [
            'Content-Type'  => 'image/png',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $request->validate([
            'contract_wa_sign_message'   => 'nullable|string|max:2000',
            'contract_wa_signed_message' => 'nullable|string|max:2000',
        ]);
        Setting::set('contract_enabled', $request->boolean('contract_enabled') ? '1' : '0', 'Kontrak Digital aktif', 'boolean', 'contract');
        Setting::set('contract_auto_send', $request->boolean('contract_auto_send') ? '1' : '0', 'Kirim kontrak otomatis saat pelanggan baru dibuat', 'boolean', 'contract');
        Setting::set('contract_wa_sign_message', trim((string) $request->input('contract_wa_sign_message', '')), 'Pesan WA permintaan tanda tangan kontrak', 'textarea', 'contract');
        Setting::set('contract_wa_signed_message', trim((string) $request->input('contract_wa_signed_message', '')), 'Pesan WA konfirmasi kontrak ditandatangani', 'textarea', 'contract');
        return back()->with('success', 'Pengaturan Kontrak Digital disimpan.');
    }

    // ── Template ─────────────────────────────────────────────────────────────

    public function templates()
    {
        if (!Contract::ready()) return $this->notReady();
        $templates = ContractTemplate::withCount('contracts')->orderByDesc('is_default')->orderBy('name')->get();
        $canManage = $this->canManageTemplates();
        return view('features.contract.admin.templates', compact('templates', 'canManage'));
    }

    public function templateCreate()
    {
        $this->authorizeTemplates();
        if (!Contract::ready()) return $this->notReady();
        $default = Contract::defaultTemplate();
        return view('features.contract.admin.template-form', [
            'template' => new ContractTemplate(['is_active' => true, 'body' => $default?->body ?? '']),
        ]);
    }

    public function templateStore(Request $request)
    {
        $this->authorizeTemplates();
        $data = $this->validatedTemplate($request);
        $t = DB::transaction(function () use ($data) {
            $hasDefault = ContractTemplate::where('is_default', true)->exists();
            if ($data['is_default'] || !$hasDefault) {
                ContractTemplate::query()->update(['is_default' => false]);
                $data['is_default'] = true;
                $data['is_active'] = true;
            }
            return ContractTemplate::create($data);
        });
        return redirect()->route('contracts.templates.index')->with('success', "Template \"{$t->name}\" dibuat.");
    }

    public function templateEdit(ContractTemplate $template)
    {
        $this->authorizeTemplates();
        return view('features.contract.admin.template-form', compact('template'));
    }

    public function templateUpdate(Request $request, ContractTemplate $template)
    {
        $this->authorizeTemplates();
        $data = $this->validatedTemplate($request);
        if ($template->is_default && !$data['is_active']) {
            return back()->withInput()->with('error', 'Template default tidak bisa dinonaktifkan. Jadikan template lain default terlebih dahulu.');
        }
        DB::transaction(function () use ($template, $data) {
            if ($data['is_default']) {
                ContractTemplate::whereKeyNot($template->id)->update(['is_default' => false]);
                $data['is_active'] = true;
            } elseif ($template->is_default) {
                $data['is_default'] = true; // minimal satu default; ganti lewat "Jadikan default" template lain
            }
            $template->update($data);
        });
        return redirect()->route('contracts.templates.index')->with('success', "Template \"{$template->name}\" diperbarui. Kontrak yang sudah dikirim tidak berubah.");
    }

    public function templateDestroy(ContractTemplate $template)
    {
        $this->authorizeTemplates();
        if ($template->is_default) return back()->with('error', 'Template default tidak bisa dihapus.');
        if ($template->contracts()->exists()) {
            $template->update(['is_active' => false]);
            return back()->with('success', "Template \"{$template->name}\" sudah dipakai kontrak — dinonaktifkan (tidak dihapus).");
        }
        $template->delete();
        return back()->with('success', 'Template dihapus.');
    }

    public function templateDefault(ContractTemplate $template)
    {
        $this->authorizeTemplates();
        DB::transaction(function () use ($template) {
            ContractTemplate::whereKeyNot($template->id)->update(['is_default' => false]);
            $template->update(['is_default' => true, 'is_active' => true]);
        });
        return back()->with('success', "Template \"{$template->name}\" dijadikan default.");
    }

    public function templatePreview(Request $request, ContractTemplate $template)
    {
        return view('features.contract.admin.template-preview', [
            'template' => $template,
            'html'     => Contract::render((string) $template->body, $this->previewVars($request)),
            'sample'   => $this->previewCustomer($request),
        ]);
    }

    /** Pratinjau isi form (belum disimpan) — dikembalikan sebagai HTML aman. */
    public function templatePreviewDraft(Request $request)
    {
        $request->validate(['body' => 'nullable|string|max:200000']);
        return response()->json(['html' => Contract::render((string) $request->input('body', ''), $this->previewVars($request))]);
    }

    private function previewCustomer(Request $request): ?Customer
    {
        $id = (int) $request->input('customer_id');
        if ($id > 0) return Customer::with('package')->find($id);
        return Customer::with('package')->where('status', 'active')->whereNotNull('package_id')->latest('id')->first();
    }

    private function previewVars(Request $request): array
    {
        $c = $this->previewCustomer($request);
        if (!$c) return Contract::sampleVars();
        $vars = Contract::variables($c);
        $vars['nomor_kontrak'] = 'KTR/' . now()->format('Y/m') . '/000000';
        return $vars;
    }

    private function validatedTemplate(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'body' => 'required|string|max:200000',
        ]);
        $data['is_default'] = $request->boolean('is_default');
        $data['is_active']  = $request->boolean('is_active');
        return $data;
    }
}
