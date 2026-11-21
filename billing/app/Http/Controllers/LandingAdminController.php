<?php
namespace App\Http\Controllers;

use App\Models\LandingSlide;
use App\Http\Controllers\Concerns\CompressesImageUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class LandingAdminController extends Controller
{
    use CompressesImageUpload;

    public function index()
    {
        $slides = LandingSlide::orderBy('order')->get();
        return view('landing-admin.index', compact('slides'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title'       => 'nullable|string|max:200',
            'subtitle'    => 'nullable|string|max:300',
            'button_text' => 'nullable|string|max:60',
            'button_url'  => 'nullable|string|max:300',
            'image'       => 'nullable|image|max:4096',
            'bg_color'    => 'nullable|string|max:20',
            'order'       => 'nullable|integer|min:0',
        ]);

        $data['is_active']   = $request->boolean('is_active', true);
        $data['show_in_app'] = $request->boolean('show_in_app', true);
        $data['order']       = $data['order'] ?? LandingSlide::max('order') + 1;

        if ($request->hasFile('image')) {
            $data['image'] = $this->storeUpload($request->file('image'), 'landing');
        }

        LandingSlide::create($data);
        return back()->with('success', 'Slide berhasil ditambahkan.');
    }

    public function update(Request $request, LandingSlide $landingSlide)
    {
        $data = $request->validate([
            'title'       => 'nullable|string|max:200',
            'subtitle'    => 'nullable|string|max:300',
            'button_text' => 'nullable|string|max:60',
            'button_url'  => 'nullable|string|max:300',
            'image'       => 'nullable|image|max:4096',
            'bg_color'    => 'nullable|string|max:20',
            'order'       => 'nullable|integer|min:0',
        ]);

        $data['is_active']   = $request->boolean('is_active');
        $data['show_in_app'] = $request->boolean('show_in_app');

        if ($request->hasFile('image')) {
            if ($landingSlide->image) Storage::disk('public')->delete($landingSlide->image);
            $data['image'] = $this->storeUpload($request->file('image'), 'landing');
        } elseif ($request->boolean('remove_image') && $landingSlide->image) {
            Storage::disk('public')->delete($landingSlide->image);
            $data['image'] = null;
        }

        $landingSlide->update($data);
        return back()->with('success', 'Slide berhasil diperbarui.');
    }

    public function destroy(LandingSlide $landingSlide)
    {
        if ($landingSlide->image) Storage::disk('public')->delete($landingSlide->image);
        $landingSlide->delete();
        return back()->with('success', 'Slide dihapus.');
    }

    public function reorder(Request $request)
    {
        $request->validate(['ids' => 'required|array', 'ids.*' => 'integer']);
        foreach ($request->ids as $order => $id) {
            LandingSlide::where('id', $id)->update(['order' => $order]);
        }
        return response()->json(['ok' => true]);
    }
}
