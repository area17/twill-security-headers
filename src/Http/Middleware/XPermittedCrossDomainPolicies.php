<?php

namespace A17\TwillSecurityHeaders\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class XPermittedCrossDomainPolicies extends Middleware
{
    public function handle(
        Request $request,
        Closure $next,
    ): Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse {
        return $this->middleware($request, $next, 'x-permitted-cross-domain-policies');
    }
}
