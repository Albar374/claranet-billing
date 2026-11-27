<?php
namespace App\Http\Controllers;

use App\Models\LpBlog;
use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Models\LpClient;
use App\Models\LpTestimonial;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class LandingPageController extends Controller
{
    use CompressesImageUpload;

    // ── Hero / General settings ───────────────────────────────────────────
    public function settings()
    {
        return view('landing-page.settings');
    }

    public function saveSettings(Request $r)
    {
        $fields = [
            'lp_hero_badge', 'lp_hero_title', 'lp_hero_subtitle',
            'lp_cta_text', 'lp_cta_url', 'lp_cta2_text', 'lp_cta2_url',
            'lp_about_title', 'lp_about_text',
            'lp_contact_enabled',
            'lp_features_title', 'lp_features_subtitle',
            'lp_testimonials_title',
            'lp_clients_title',
            'lp_blog_title',
            'lp_footer_text',
        ];
        foreach ($fields as $key) {
            Setting::set($key, $r->input($key, ''));
        }
        if (in_array($r->input('lp_theme_color'), ['ungu', 'biru'], true)) {
            Setting::set('lp_theme_color', $r->input('lp_theme_color'));
        }
        if ($r->hasFile('lp_hero_image')) {
            $path = $this->storeUpload($r->file('lp_hero_image'), 'landing');
            Setting::set('lp_hero_image', $path);
        }
        return back()->with('success', 'Pengaturan landing page disimpan.');
    }

    // ── Blog ─────────────────────────────────────────────────────────────
    public function blogIndex()
    {
        $blogs = LpBlog::orderByDesc('published_at')->paginate(20);
        return view('landing-page.blog.index', compact('blogs'));
    }

    public function blogCreate()
    {
        return view('landing-page.blog.form', ['blog' => new LpBlog]);
    }

    public function blogStore(Request $r)
    {
        $data = $r->validate([
            'title'        => 'required|string|max:255',
            'excerpt'      => 'nullable|string|max:500',
            'content'      => 'nullable|string',
            'category'     => 'nullable|string|max:100',
            'author'       => 'nullable|string|max:100',
            'published_at' => 'nullable|date',
            'is_published' => 'boolean',
            'image'        => 'nullable|image|mimes:jpeg,jpg,png,webp,gif|max:2048',
        ]);
        $data['slug'] = LpBlog::generateSlug($data['title']);
        $data['is_published'] = $r->boolean('is_published');
        if ($r->hasFile('image')) {
            $data['image'] = $this->storeUpload($r->file('image'), 'landing/blog');
        }
        LpBlog::create($data);
        return redirect()->route('lp.blog.index')->with('success', 'Artikel disimpan.');
    }

    public function blogEdit(LpBlog $blog)
    {
        return view('landing-page.blog.form', compact('blog'));
    }

    public function blogUpdate(Request $r, LpBlog $blog)
    {
        $data = $r->validate([
            'title'        => 'required|string|max:255',
            'excerpt'      => 'nullable|string|max:500',
            'content'      => 'nullable|string',
            'category'     => 'nullable|string|max:100',
            'author'       => 'nullable|string|max:100',
            'published_at' => 'nullable|date',
            'is_published' => 'boolean',
            'image'        => 'nullable|image|mimes:jpeg,jpg,png,webp,gif|max:2048',
        ]);
        $data['is_published'] = $r->boolean('is_published');
        if ($r->hasFile('image')) {
            if ($blog->image) Storage::disk('public')->delete($blog->image);
            $data['image'] = $this->storeUpload($r->file('image'), 'landing/blog');
        }
        $blog->update($data);
        return redirect()->route('lp.blog.index')->with('success', 'Artikel diperbarui.');
    }

    public function blogDestroy(LpBlog $blog)
    {
        if ($blog->image) Storage::disk('public')->delete($blog->image);
        $blog->delete();
        return back()->with('success', 'Artikel dihapus.');
    }

    // ── Clients ──────────────────────────────────────────────────────────
    public function clients()
    {
        $clients = LpClient::orderBy('sort_order')->get();
        return view('landing-page.clients', compact('clients'));
    }

    public function clientStore(Request $r)
    {
        $data = $r->validate([
            'name'       => 'required|string|max:100',
            'url'        => 'nullable|url|max:255',
            'sort_order' => 'integer',
            'logo'       => 'nullable|image|mimes:jpeg,jpg,png,webp,svg|max:1024',
        ]);
        if ($r->hasFile('logo')) {
            $data['logo'] = $this->storeUpload($r->file('logo'), 'landing/clients');
        }
        LpClient::create($data);
        return back()->with('success', 'Client ditambahkan.');
    }

    public function clientUpdate(Request $r, LpClient $client)
    {
        $data = $r->validate([
            'name'       => 'required|string|max:100',
            'url'        => 'nullable|url|max:255',
            'sort_order' => 'integer',
            'is_active'  => 'boolean',
            'logo'       => 'nullable|image|mimes:jpeg,jpg,png,webp,svg|max:1024',
        ]);
        $data['is_active'] = $r->boolean('is_active');
        if ($r->hasFile('logo')) {
            if ($client->logo) Storage::disk('public')->delete($client->logo);
            $data['logo'] = $this->storeUpload($r->file('logo'), 'landing/clients');
        }
        $client->update($data);
        return back()->with('success', 'Client diperbarui.');
    }

    public function clientDestroy(LpClient $client)
    {
        if ($client->logo) Storage::disk('public')->delete($client->logo);
        $client->delete();
        return back()->with('success', 'Client dihapus.');
    }

    // ── Testimonials ─────────────────────────────────────────────────────
    public function testimonials()
    {
        $testimonials = LpTestimonial::orderBy('sort_order')->get();
        return view('landing-page.testimonials', compact('testimonials'));
    }

    public function testimonialStore(Request $r)
    {
        $data = $r->validate([
            'name'         => 'required|string|max:100',
            'position'     => 'nullable|string|max:100',
            'company'      => 'nullable|string|max:100',
            'content'      => 'required|string',
            'sort_order'   => 'integer',
            'avatar'       => 'nullable|image|mimes:jpeg,jpg,png,webp|max:1024',
            'company_logo' => 'nullable|image|mimes:jpeg,jpg,png,webp,svg|max:512',
        ]);
        if ($r->hasFile('avatar')) {
            $data['avatar'] = $this->storeUpload($r->file('avatar'), 'landing/testimonials');
        }
        if ($r->hasFile('company_logo')) {
            $data['company_logo'] = $this->storeUpload($r->file('company_logo'), 'landing/testimonials');
        }
        LpTestimonial::create($data);
        return back()->with('success', 'Testimonial ditambahkan.');
    }

    public function testimonialUpdate(Request $r, LpTestimonial $testimonial)
    {
        $data = $r->validate([
            'name'         => 'required|string|max:100',
            'position'     => 'nullable|string|max:100',
            'company'      => 'nullable|string|max:100',
            'content'      => 'required|string',
            'sort_order'   => 'integer',
            'is_active'    => 'boolean',
            'avatar'       => 'nullable|image|mimes:jpeg,jpg,png,webp|max:1024',
            'company_logo' => 'nullable|image|mimes:jpeg,jpg,png,webp,svg|max:512',
        ]);
        $data['is_active'] = $r->boolean('is_active');
        if ($r->hasFile('avatar')) {
            if ($testimonial->avatar) Storage::disk('public')->delete($testimonial->avatar);
            $data['avatar'] = $this->storeUpload($r->file('avatar'), 'landing/testimonials');
        }
        if ($r->hasFile('company_logo')) {
            if ($testimonial->company_logo) Storage::disk('public')->delete($testimonial->company_logo);
            $data['company_logo'] = $this->storeUpload($r->file('company_logo'), 'landing/testimonials');
        }
        $testimonial->update($data);
        return back()->with('success', 'Testimonial diperbarui.');
    }

    public function testimonialDestroy(LpTestimonial $testimonial)
    {
        if ($testimonial->avatar) Storage::disk('public')->delete($testimonial->avatar);
        if ($testimonial->company_logo) Storage::disk('public')->delete($testimonial->company_logo);
        $testimonial->delete();
        return back()->with('success', 'Testimonial dihapus.');
    }
}
