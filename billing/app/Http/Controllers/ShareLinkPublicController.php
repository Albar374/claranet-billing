<?php
namespace App\Http\Controllers;

use App\Models\ShareLink;

class ShareLinkPublicController extends Controller
{
    public function show()
    {
        $links    = ShareLink::active()->ordered()->get();
        $title    = setting('sharelink_title', config('app.name'));
        $subtitle = setting('sharelink_subtitle', '');
        $logo     = setting('sharelink_logo', '');

        return view('sharelink.public', compact('links', 'title', 'subtitle', 'logo'));
    }
}
