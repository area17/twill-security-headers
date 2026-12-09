<?php

namespace A17\TwillSecurityHeaders\Http\Requests;

use A17\Twill\Http\Requests\Admin\Request;
use A17\TwillSecurityHeaders\Services\Headers\Header;
use A17\TwillSecurityHeaders\Services\Headers\RemoveUnwanted;
use A17\TwillSecurityHeaders\Support\Permissions;
use Closure;
use Illuminate\Support\Facades\Gate;

class TwillSecurityHeaderRequest extends Request
{
    private const SHORT_FIELDS = [
        'cross_origin_opener_policy',
        'cross_origin_resource_policy',
        'cross_origin_embedder_policy',
        'x_permitted_cross_domain_policies',
    ];

    private const VALUE_FIELDS = [
        'hsts',
        'csp_block',
        'csp_report_only',
        'permissions_policy',
        'referrer_policy',
        'x_content_type_policy',
        'x_frame_policy',
    ];

    private const BOOLEAN_FIELDS = [
        'published',
        'csp_enabled',
        'hsts_enabled',
        'permissions_policy_enabled',
        'referrer_policy_enabled',
        'x_content_type_policy_enabled',
        'x_frame_policy_enabled',
        'cross_origin_opener_policy_enabled',
        'cross_origin_resource_policy_enabled',
        'cross_origin_embedder_policy_enabled',
        'x_permitted_cross_domain_policies_enabled',
        'csp_generate_nonce',
        'sri_enabled',
    ];

    public function authorize(): bool
    {
        return !Permissions::gated() || Gate::allows(Permissions::ability());
    }

    /**
     * @return array<string, list<string|Closure>>
     */
    public function rulesForCreate(): array
    {
        return $this->headerRules();
    }

    /**
     * @return array<string, list<string|Closure>>
     */
    public function rulesForUpdate(): array
    {
        return $this->headerRules();
    }

    /**
     * @return array<string, list<string|Closure>>
     */
    private function headerRules(): array
    {
        $rules = [];

        foreach (self::VALUE_FIELDS as $field) {
            $rules[$field] = $this->headerValue(4096);
        }

        foreach (self::SHORT_FIELDS as $field) {
            $rules[$field] = $this->headerValue(255);
        }

        foreach (self::BOOLEAN_FIELDS as $field) {
            $rules[$field] = ['nullable', 'boolean'];
        }

        $rules['unwanted_headers'] = [...$this->headerValue(4096), $this->withoutProtectedHeaders()];

        return $rules;
    }

    /**
     * @return list<string>
     */
    private function headerValue(int $max): array
    {
        return ['nullable', 'string', 'max:' . $max, 'not_regex:' . Header::CONTROL_CHARACTERS];
    }

    private function withoutProtectedHeaders(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (!is_string($value)) {
                return;
            }

            foreach (explode(',', $value) as $name) {
                if (in_array(strtolower(trim($name)), RemoveUnwanted::NEVER_REMOVABLE, true)) {
                    $fail('The :attribute must not list Set-Cookie or Content-Security-Policy.');

                    return;
                }
            }
        };
    }
}
