<?php

namespace App\Http\Controllers;

use App\Support\Features\Csat;
use Illuminate\Http\Request;

/** Halaman publik survei kepuasan /survei/{token} (tanpa login, mobile-first). */
class CsatPublicController extends Controller
{
    public function show(string $token)
    {
        $survey = Csat::findByToken($token);
        abort_unless($survey, 404);
        if (!$survey->opened_at) $survey->forceFill(['opened_at' => now()])->save();

        $ticketNo = null;
        if ($survey->ticket_id) {
            try { $ticketNo = $survey->ticket()->value('ticket_number'); } catch (\Throwable) {}
        }

        $logo = null;
        try { $logo = storage_url(brand_logo_path()); } catch (\Throwable) {}

        return view('csat.public', [
            'survey'   => $survey,
            'ticketNo' => $ticketNo,
            'aspects'  => Csat::ASPECTS,
            'isp'      => (string) setting('company_name', config('app.name')),
            'logo'     => $logo,
            'state'    => $survey->isResponded() ? 'done' : ($survey->isExpired() ? 'expired' : 'form'),
        ]);
    }

    public function submit(Request $request, string $token)
    {
        $survey = Csat::findByToken($token);
        abort_unless($survey, 404);
        if ($survey->isResponded() || $survey->isExpired()) {
            return redirect()->to($survey->publicUrl());
        }

        $rules = ['comment' => 'nullable|string|max:1000'];
        if ($survey->isNps()) {
            $rules['nps_score'] = 'required|integer|between:0,10';
        } else {
            $rules['rating'] = 'required|integer|between:1,5';
            foreach (array_keys(Csat::ASPECTS) as $a) $rules[$a] = 'nullable|integer|between:1,5';
        }
        $data = $request->validate($rules, [
            'rating.required'    => 'Silakan pilih jumlah bintang.',
            'nps_score.required' => 'Silakan pilih nilai 0-10.',
        ]);

        Csat::submit($survey, $data);
        return redirect()->to($survey->publicUrl());
    }
}
