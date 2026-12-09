<?php

namespace A17\TwillSecurityHeaders\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use A17\TwillSecurityHeaders\Support\Facades\TwillSecurityHeaders;

abstract class Middleware
{
    protected string $type = '*';

    protected function handleRequest(
        Request $request,
        Closure $next,
    ): Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse {
        $excluded = $this->isExcluded($request);

        // before the page is drawn: its script and style tags must carry the nonce the header will name (if there is one)
        if (!$excluded) {
            TwillSecurityHeaders::prepareNonce();
        }

        $response = $next($request);

        if (
            !$response instanceof Response &&
            !$response instanceof RedirectResponse &&
            !$response instanceof JsonResponse &&
            !$response instanceof BinaryFileResponse &&
            !$response instanceof StreamedResponse
        ) {
            throw new \UnexpectedValueException(
                'Twill security headers middleware expected a Response from the pipeline, got ' .
                    get_debug_type($response),
            );
        }

        return $excluded ? $response : TwillSecurityHeaders::middleware($response, $this->type);
    }

    protected function isExcluded(Request $request): bool
    {
        $except = config('twill-security-headers.middleware.except', []);

        if (!is_array($except)) {
            return false;
        }

        foreach ($except as $entry) {
            if (is_string($entry) && $entry !== '' && ($request->routeIs($entry) || $request->is($entry))) {
                return true;
            }
        }

        return false;
    }

    protected function middleware(
        Request $request,
        Closure $next,
        string $type = '*',
    ): Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse {
        $this->setType($type);

        return $this->handleRequest($request, $next);
    }

    protected function setType(string $type): void
    {
        $this->type = $type;
    }
}
