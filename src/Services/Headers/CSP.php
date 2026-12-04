<?php

namespace A17\TwillSecurityHeaders\Services\Headers;

use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use A17\TwillSecurityHeaders\Services\Helpers;
use A17\TwillSecurityHeaders\Support\Facades\TwillSecurityHeaders;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CSP extends Header
{
    public function setHeaders(
        Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse $response,
        array $header,
    ): void {
        if (
            TwillSecurityHeaders::runningOnTwill() &&
            !config()->boolean('twill-security-headers.middleware.csp_inside_twill', false)
        ) {
            $this->setAdminHeader($response);

            return;
        }

        if (!$this->enabled($header)) {
            return;
        }

        if (
            filled($header = $this->sanitizeHeaderString($this->securityHeaders->csp_block)) &&
            !$this->shouldKeep($response, 'Content-Security-Policy')
        ) {
            $response->headers->set('Content-Security-Policy', $this->addNonce($header));
        }

        if (
            filled($header = $this->sanitizeHeaderString($this->securityHeaders->csp_report_only)) &&
            !$this->shouldKeep($response, 'Content-Security-Policy-Report-Only')
        ) {
            $response->headers->set('Content-Security-Policy-Report-Only', $this->addNonce($header));
        }
    }

    protected function setAdminHeader(
        Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse $response,
    ): void {
        $policy = config('twill-security-headers.middleware.admin_csp');

        if (!$this->securityHeaders->published || !is_string($policy)) {
            return;
        }

        $policy = $this->sanitizeHeaderString($policy);

        if (blank($policy) || $this->shouldKeep($response, 'Content-Security-Policy')) {
            return;
        }

        $response->headers->set('Content-Security-Policy', $policy);
    }

    public function addNonce(string $header): string
    {
        if (!$this->securityHeaders->csp_generate_nonce) {
            return $header;
        }

        // Remove old nonce
        $pattern = "/ 'nonce-.*?'/";
        $replacement = '';
        $header = preg_replace($pattern, $replacement, $header) ?? '';

        // Add nonce
        $search = ['script-src', 'script-src-elem', 'style-src', 'style-src-elem'];

        foreach ($search as $value) {
            $pattern = "/($value\s)/";

            $replacement = "$1'nonce-" . Helpers::nonce() . "' ";

            $header = preg_replace($pattern, $replacement, $header) ?? '';
        }

        return $header;
    }
}
