<?php
namespace App\Http\Controllers;

use App\Models\ShareLink;
use Illuminate\Http\Request;

class ShareLinkController extends Controller
{
    public function index()
    {
        $links        = ShareLink::ordered()->get();
        $publicUrl    = route('sharelink.public');
        $pageTitle    = setting('sharelink_title', config('app.name'));
        $pageSubtitle = setting('sharelink_subtitle', 'Klik tombol di bawah untuk akses cepat ke layanan kami.');
        $pageLogo     = setting('sharelink_logo', '');

        return view('sharelink.index', compact('links', 'publicUrl', 'pageTitle', 'pageSubtitle', 'pageLogo'));
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $data['sort_order'] = (int) (ShareLink::max('sort_order') ?? 0) + 1;
        ShareLink::create($data);
        return back()->with('success', 'Tombol berhasil ditambahkan.');
    }

    public function update(Request $request, ShareLink $shareLink)
    {
        $data = $this->validateData($request);
        $shareLink->update($data);
        return back()->with('success', 'Tombol berhasil diperbarui.');
    }

    public function destroy(ShareLink $shareLink)
    {
        $shareLink->delete();
        return back()->with('success', 'Tombol dihapus.');
    }

    /** Update urutan via drag-drop (frontend kirim array of ids). */
    public function reorder(Request $request)
    {
        $ids = $request->input('ids', []);
        foreach ($ids as $order => $id) {
            ShareLink::where('id', $id)->update(['sort_order' => $order + 1]);
        }
        return response()->json(['ok' => true]);
    }

    /** Update setting halaman (title, subtitle, logo). */
    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'sharelink_title'    => 'nullable|string|max:150',
            'sharelink_subtitle' => 'nullable|string|max:300',
            'logo'               => 'nullable|image|mimes:jpg,jpeg,png,webp,svg|max:2048',
        ]);

        $currentLogo = (string) setting('sharelink_logo', '');

        // Label map untuk display di Pengaturan (kolom `label` di tabel settings NOT NULL).
        $labels = [
            'sharelink_title'    => 'Judul Halaman Sharelink',
            'sharelink_subtitle' => 'Sub-judul Halaman Sharelink',
            'sharelink_logo'     => 'Logo Halaman Sharelink',
        ];

        $saveSetting = function (string $key, string $value) use ($labels) {
            \App\Models\Setting::updateOrCreate(
                ['key' => $key],
                [
                    'value' => $value,
                    'label' => $labels[$key] ?? $key,
                    'group' => 'sharelink',
                    'type'  => 'text',
                ]
            );
            \Illuminate\Support\Facades\Cache::forget("setting.$key");
        };

        // Handle upload logo (kalau ada)
        if ($request->hasFile('logo')) {
            // Hapus logo lama supaya tidak menumpuk
            if ($currentLogo && \Illuminate\Support\Facades\Storage::disk('public')->exists($currentLogo)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($currentLogo);
            }
            $path = $request->file('logo')->store('sharelink', 'public');
            $saveSetting('sharelink_logo', $path);
        }
        // Hapus logo (kalau user centang remove)
        elseif ($request->boolean('remove_logo')) {
            if ($currentLogo && \Illuminate\Support\Facades\Storage::disk('public')->exists($currentLogo)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($currentLogo);
            }
            $saveSetting('sharelink_logo', '');
        }

        // Update field teks
        foreach (['sharelink_title', 'sharelink_subtitle'] as $key) {
            if (array_key_exists($key, $data)) {
                $saveSetting($key, (string) ($data[$key] ?? ''));
            }
        }

        return back()->with('success', 'Pengaturan halaman berhasil disimpan.');
    }

    private function validateData(Request $request): array
    {
        $data = $request->validate([
            'label' => 'required|string|max:100',
            'icon'  => 'nullable|string|max:80',
            'url'   => 'required|string|max:500',
            'color' => 'nullable|in:blue,green,red,yellow,purple,pink,indigo,gray,sky,emerald,amber,rose,teal',
        ]);

        // Boolean fields handled secara eksplisit untuk hindari ambiguitas hidden+checkbox.
        // $request->boolean() membaca dari `last value wins` PHP — checkbox checked = true,
        // checkbox unchecked = false (hanya hidden=0 yang sampai server).
        $data['target_blank'] = $request->boolean('target_blank');
        $data['is_active']    = $request->boolean('is_active');

        return $data;
    }
}
