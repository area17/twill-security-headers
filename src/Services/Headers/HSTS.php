<?php

namespace A17\TwillSecurityHeaders\Services\Headers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HSTS extends Header
{
    /**
     * @param  array<string, mixed>  $header
     */
    public function setHeaders(
        Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse $response,
        array $header,
    ): void {
        if (!$this->allowed($header)) {
            return;
        }

        parent::setHeaders($response, $header);
    }

    /**
     * HSTS is sent only over HTTPS, and only in the configured environments.
     *
     * @param  array<string, mixed>  $header
     */
    protected function allowed(array $header): bool
    {
        $environments = array_key_exists('environments', $header) ? $header['environments'] : ['production'];

        if (!is_array($environments)) {
            return false;
        }

        $environments = array_values(array_filter($environments, 'is_string'));

        return request()->isSecure() && app()->environment($environments);
    }
}
