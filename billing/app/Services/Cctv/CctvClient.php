<?php

namespace App\Services\Cctv;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Klien HTTP server-side billing → mesin CCTV (config cctv.internal_url) memakai CctvSso::systemToken().
 * Path relatif terhadap /api, contoh: get('/cameras'), put('/system/settings', [...]).
 * Error jaringan / HTTP ≥ 400 → CctvException dengan pesan ramah (Bahasa Indonesia).
 */
class CctvClient
{
    public function __construct(
        protected ?string $baseUrl = null,
        protected ?float $timeout = null,
    ) {
        $this->baseUrl = rtrim($baseUrl ?? (string) config('cctv.internal_url', 'http://cctv:4200'), '/');
        $this->timeout = $timeout ?? (float) config('cctv.timeout', 4);
    }

    public function get(string $path, array $data = []): mixed
    {
        return $this->request('GET', $path, $data);
    }

    public function post(string $path, array $data = []): mixed
    {
        return $this->request('POST', $path, $data);
    }

    public function put(string $path, array $data = []): mixed
    {
        return $this->request('PUT', $path, $data);
    }

    public function patch(string $path, array $data = []): mixed
    {
        return $this->request('PATCH', $path, $data);
    }

    public function delete(string $path, array $data = []): mixed
    {
        return $this->request('DELETE', $path, $data);
    }

    /**
     * Status koneksi mesin, tidak pernah melempar.
     * @return array{enabled:bool, configured:bool, online:bool, message:?string, data:mixed}
     */
    public function health(): array
    {
        $out = [
            'enabled'    => CctvSso::enabled(),
            'configured' => CctvSso::configured(),
            'online'     => false,
            'message'    => null,
            'data'       => null,
        ];
        if (!$out['enabled']) {
            $out['message'] = 'Fitur CCTV dinonaktifkan (CCTV_ENABLED=false).';
            return $out;
        }
        if (!$out['configured']) {
            $out['message'] = 'CCTV_SSO_SECRET belum diatur di .env billing.';
            return $out;
        }
        try {
            $out['data']   = $this->withTimeout(min($this->timeout, 2.5))->get('/health');
            $out['online'] = true;
        } catch (CctvException $e) {
            $out['message'] = $e->getMessage();
        }
        return $out;
    }

    public function withTimeout(float $seconds): static
    {
        $c = clone $this;
        $c->timeout = $seconds;
        return $c;
    }

    protected function request(string $method, string $path, array $data = []): mixed
    {
        if (!CctvSso::enabled()) {
            throw new CctvException('Fitur CCTV dinonaktifkan.');
        }

        $url = $this->baseUrl . '/api/' . ltrim($path, '/');

        try {
            $req = Http::withToken(CctvSso::systemToken())
                ->acceptJson()
                ->connectTimeout(min(2.0, $this->timeout))
                ->timeout($this->timeout);

            $res = match ($method) {
                'GET'    => $req->get($url, $data),
                'POST'   => $req->post($url, $data),
                'PUT'    => $req->put($url, $data),
                'PATCH'  => $req->patch($url, $data),
                'DELETE' => $req->delete($url, $data),
                default  => throw new CctvException('Metode tidak didukung.'),
            };
        } catch (ConnectionException $e) {
            throw new CctvException('Server CCTV tidak terhubung.', 0, $e);
        } catch (RuntimeException $e) {
            if ($e instanceof CctvException) throw $e;
            throw new CctvException('Server CCTV tidak terhubung: ' . $e->getMessage(), 0, $e);
        }

        if ($res->failed()) {
            $msg = $res->json('error') ?? $res->json('message') ?? null;
            $msg = is_string($msg) && $msg !== '' ? $msg : ('Server CCTV membalas HTTP ' . $res->status() . '.');
            throw new CctvException($msg, $res->status());
        }

        $json = $res->json();
        return $json ?? $res->body();
    }
}
