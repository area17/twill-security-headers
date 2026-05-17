@extends('twill::layouts.form', ['disableContentFieldset' => true])

@section('fieldsets')
    @if (config('twill-security-headers.sri.enabled') &&
            \Illuminate\Support\Facades\Route::has('twill.twillSecurityHeaders.sri.index'))
        <a17-fieldset title="Subresource Integrity (SRI)" id="sri-section" :open="true">
            @formField('checkbox', [
                'name' => 'sri_enabled',
                'label' => 'Enabled',
                'note' => 'When off, rendered tags drop the integrity and crossorigin attributes (local mirroring continues so re-enabling is instant).',
            ])

            <div style="margin-top: 1rem;">
                Mirror third-party JS/CSS to your origin and render <code>integrity</code> attributes from the mirrored
                bytes.
                <a href="{{ route('twill.twillSecurityHeaders.sri.index') }}">Manage SRI assets &rarr;</a>
            </div>
        </a17-fieldset>
    @endif

    <a17-fieldset title="Unwanted headers" id="unwanted-headers" :open="true">
        @formField('input', [
            'name' => 'unwanted_headers',
            'label' => 'Unwanted headers',
            'note' => 'List all separated by comma (,)',
        ])
    </a17-fieldset>

    @foreach ($form_fields['headers'] as $header)
        <a17-fieldset title="{{ $header['form']['title'] }}" id="id-{{ $header['type'] }}" :open="true">
            @include('twill-security-headers::admin.form-' . $header['type'])
        </a17-fieldset>
    @endforeach
@stop
