<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\PromoCredit;
use App\Models\PromoReferral;
use App\Support\Features\Promo;
use Illuminate\Http\Request;

/** Portal pelanggan (Ajak Teman / referal) + cek kode promo publik (form pendaftaran). */
class PromoPortalController extends Controller
{
    /** GET /promo/cek?code=XXX&package_id= — publik, di-throttle. */
    public function check(Request $request)
    {
        $pkg = $request->integer('package_id') ?: null;
        return response()->json(Promo::publicCheck((string) $request->query('code', ''), $pkg));
    }

    /** GET /pelanggan/ajak-teman */
    public function referral()
    {
        $customer = Customer::with('package')->findOrFail(session('customer_portal_id'));
        $enabled = Promo::ready() && (string) Promo::setting('promo_referral_enabled') === '1';
        $code = $enabled ? Promo::referralCodeFor($customer) : null;
        $conn = Promo::connOf($customer);

        $referrals = $enabled ? PromoReferral::where('conn', $conn)->where('referrer_customer_id', $customer->id)->latest('id')->limit(50)->get() : collect();
        $names = [];
        if ($referrals->isNotEmpty()) {
            $names = Customer::on($conn)->whereIn('id', $referrals->pluck('referee_customer_id'))->pluck('name', 'id')->all();
        }
        $credit = $enabled ? (float) PromoCredit::where('conn', $conn)->where('customer_id', $customer->id)->where('status', 'pending')->sum('amount') : 0;

        $rewardType = (string) Promo::setting('promo_referral_reward_type');
        $rewardLabel = $rewardType === 'points'
            ? number_format((int) Promo::setting('promo_referral_reward_points'), 0, ',', '.') . ' poin'
            : Promo::rupiah((float) Promo::setting('promo_referral_reward_amount')) . ($rewardType === 'wallet' ? ' saldo' : ' potongan tagihan');

        return view('portal.referral', [
            'customer'     => $customer,
            'enabled'      => $enabled,
            'code'         => $code,
            'shareUrl'     => $code ? Promo::shareUrl($code) : null,
            'shareText'    => $code ? Promo::shareText($customer, $code) : null,
            'referrals'    => $referrals,
            'names'        => $names,
            'credit'       => $credit,
            'rewardLabel'  => $rewardLabel,
            'refereeLabel' => Promo::refereeDiscountLabel(),
        ]);
    }
}
