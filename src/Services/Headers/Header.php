<?php

namespace A17\TwillSecurityHeaders\Services\Headers;

use Illuminate\Support\Str;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use A17\TwillSecurityHeaders\Models\TwillSecurityHeader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use A17\TwillSecurityHeaders\Repositories\TwillSecurityHeaderRepository;

class Header
{
    /** Every C0 control character and DEL except tab (0x09). Shared by request validation and runtime stripping. */
    public const CONTROL_CHARACTERS = '/[\x00-\x08\x0A-\x1F\x7F]/';

    protected TwillSecurityHeader $securityHeaders;

    public function __construct()
    {
        $this->securityHeaders = $this->getModel();
    }

    /**
     * @param  array<string, mixed>  $header
     */
    public function setHeaders(
        Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse $response,
        array $header,
    ): void {
        if (!$this->enabled($header)) {
            return;
        }

        $responseHeader = $this->compileHeader($header);
        $headerName = $header['header'] ?? null;

        if (!is_string($headerName) || blank($responseHeader)) {
            return;
        }

        if ($this->shouldKeep($response, $headerName)) {
            return;
        }

        if (is_string($responseHeader)) {
            $response->headers->set($headerName, $this->sanitizeHeaderString($responseHeader));

            return;
        }

        if (is_array($responseHeader)) {
            $response->headers->set(
                $headerName,
                array_map(
                    fn(string $value): string => $this->stripControlCharacters($value),
                    array_values(array_filter($responseHeader, 'is_string')),
                ),
            );
        }
    }

    protected function shouldKeep(
        Response|RedirectResponse|JsonResponse|BinaryFileResponse|StreamedResponse $response,
        string $name,
    ): bool {
        return config()->boolean('twill-security-headers.middleware.keep_existing', false) &&
            filled($response->headers->get($name));
    }

    /**
     * @param  array<string, mixed>  $header
     */
    protected function compileHeader(array $header): mixed
    {
        $type = $header['type'] ?? null;

        if (!is_string($type)) {
            return null;
        }

        return $this->securityHeaders->{$this->snake($type)};
    }

    public function getModel(): TwillSecurityHeader
    {
        return app(TwillSecurityHeaderRepository::class)->theOnlyOne();
    }

    /**
     * @param  array<string, mixed>  $header
     */
    protected function enabled(array $header): bool
    {
        $type = $header['type'] ?? null;

        if (!is_string($type)) {
            return false;
        }

        return (bool) $this->securityHeaders->published &&
            (bool) $this->securityHeaders->{$this->snake($type) . '_enabled'};
    }

    public function snake(string $string): string
    {
        return Str::snake(Str::camel($string));
    }

    public function sanitizeHeaderString(?string $header): ?string
    {
        if (!is_string($header)) {
            return $header;
        }

        return $this->stripControlCharacters($header);
    }

    private function stripControlCharacters(string $value): string
    {
        return preg_replace(self::CONTROL_CHARACTERS, '', $value) ?? '';
    }
}
