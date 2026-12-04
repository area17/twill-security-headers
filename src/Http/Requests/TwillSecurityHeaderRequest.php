<?php

namespace A17\TwillSecurityHeaders\Http\Requests;

use A17\Twill\Http\Requests\Admin\Request;
use A17\TwillSecurityHeaders\Support\Permissions;
use Illuminate\Support\Facades\Gate;

class TwillSecurityHeaderRequest extends Request
{
    public function authorize(): bool
    {
        return !Permissions::gated() || Gate::allows(Permissions::ability());
    }

    public function rulesForCreate(): array
    {
        return [];
    }

    public function rulesForUpdate(): array
    {
        return [];
    }
}
