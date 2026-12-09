<?php

namespace A17\TwillSecurityHeaders\Support\Facades;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use A17\TwillSecurityHeaders\Services\TwillSecurityHeaders as TwillSecurityHeadersService;

/**
 * @method static Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse middleware(Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse $response, string|array<int, string> $type = '*')
 * @method static \A17\TwillSecurityHeaders\Models\TwillSecurityHeader|null current()
 * @method static string nonce()
 * @method static void configureNonce()
 * @method static void prepareNonce()
 * @method static bool generatesNonce()
 * @method static \Illuminate\Support\Collection<string, mixed> getAvailableHeaders()
 * @method static bool runningOnTwill()
 */
class TwillSecurityHeaders extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return TwillSecurityHeadersService::class;
    }
}
