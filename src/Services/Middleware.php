<?php

namespace A17\TwillSecurityHeaders\Services;

use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use A17\TwillSecurityHeaders\Services\Headers\RemoveUnwanted;

trait Middleware
{
    /**
     * @param  string|array<int, string>  $types
     */
    public function middleware(
        Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse $response,
        string|array $types = '*',
    ): Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse {
        if ($this->config('middleware.enabled_inside_twill') || !$this->runningOnTwill()) {
            $normalizedTypes = is_array($types) ? array_values(array_filter($types, 'is_string')) : $types;

            $this->getHeaders($normalizedTypes)->each(function (mixed $header) use ($response): void {
                if (!is_array($header)) {
                    return;
                }

                $stringKeyed = [];

                foreach ($header as $k => $v) {
                    if (is_string($k)) {
                        $stringKeyed[$k] = $v;
                    }
                }

                $this->setHeaders($response, $stringKeyed);
            });
        }

        $this->removeUnwantedHeaders($response);

        return $response;
    }

    /**
     * @param  string|array<int, string>  $type
     */
    protected function getHeaders(string|array $type): Collection
    {
        $headers = \A17\TwillSecurityHeaders\Support\Facades\TwillSecurityHeaders::getAvailableHeaders();

        if ($type !== '*') {
            $headers = $headers->only(is_array($type) ? $type : [$type]);
        }

        // inside Twill every header but the CSP (the admin needs inline scripts and styles), unless asked for
        if ($this->runningOnTwill() && !$this->config('middleware.csp_inside_twill')) {
            $headers = $headers->reject(fn(mixed $header): bool => is_array($header) && ($header['type'] ?? null) === 'csp');
        }

        return $headers;
    }

    /**
     * @param  array<string, mixed>  $header
     */
    public function setHeaders(
        Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse $response,
        array $header,
    ): void {
        $service = $header['service'] ?? null;

        if (!is_string($service)) {
            return;
        }

        $instance = app($service);

        if (is_object($instance) && method_exists($instance, 'setHeaders')) {
            $instance->setHeaders($response, $header);
        }
    }

    public function removeUnwantedHeaders(
        Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse $response,
    ): void {
        app(RemoveUnwanted::class)->remove($response);
    }
}
