<?php

namespace App\Models;

use App\Services\CompanyContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * Override PersonalAccessToken Sanctum untuk dukungan dual-database.
 *
 * findToken() default-nya hanya cari di koneksi default. Di setup multi-company
 * (mysql + mysql_b), token customer Perusahaan B disimpan di mysql_b. Kalau
 * request datang tanpa default ter-switch (mis. middleware tidak jalan karena
 * route cache lama), default = mysql → token tidak ketemu → 401.
 *
 * Override ini cari token di KEDUA DB. Saat ditemukan di mysql_b, model
 * instance dipindah ke koneksi tersebut sehingga `tokenable` resolve dari
 * mysql_b juga.
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    public static function findToken($token)
    {
        if (!str_contains($token, '|')) {
            return parent::findToken($token);
        }

        [$id, $rawToken] = explode('|', $token, 2);
        $hash = hash('sha256', $rawToken);

        // Cek di mysql dulu (canonical), lalu mysql_b
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            try {
                $instance = (new static)->setConnection($conn);
                $row = $instance->newQuery()
                    ->where($instance->getKeyName(), $id)
                    ->where('token', $hash)
                    ->first();
                if ($row) {
                    // Kalau token ada di mysql_b, ALSO switch default connection
                    // supaya `tokenable` resolve dari DB yang sama. Tanpa ini,
                    // Customer::find($id) jalan di koneksi default (mysql)
                    // dan return null untuk Customer Perusahaan B.
                    // Default connection SELALU disamakan dgn DB pemilik token (A maupun B)
                    // agar query controller tidak jalan di DB perusahaan lain (anti IDOR).
                    $company = $conn === CompanyContext::CONNECTION_B
                        ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A;
                    DB::setDefaultConnection($conn);
                    config(['database.default' => $conn]);
                    app(CompanyContext::class)->set($company);
                    return $row;
                }
            } catch (\Throwable) {
                // koneksi tidak tersedia → coba berikutnya
            }
        }

        return null;
    }
}
