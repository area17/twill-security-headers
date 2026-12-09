@extends('twill::layouts.form')

@section('contentFields')
    @if ($item->exists && filled($item->current_hash))
        <a17-fieldset title="Current mirror" id="sri-current" :open="true">
            @formField('input', [
                'name' => 'current_hash_display',
                'label' => 'Integrity hash',
                'fieldValue' => $item->current_hash,
                'disabled' => true,
            ])

            @formField('input', [
                'name' => 'current_path_display',
                'label' => 'Stored path',
                'fieldValue' => $item->current_path,
                'disabled' => true,
            ])

            @formField('input', [
                'name' => 'current_bytes_display',
                'label' => 'Bytes',
                'fieldValue' => $item->current_bytes,
                'disabled' => true,
            ])

            @formField('input', [
                'name' => 'last_fetched_at_display',
                'label' => 'Last fetched',
                'fieldValue' => optional($item->last_fetched_at)->toIso8601String(),
                'disabled' => true,
            ])

            @formField('input', [
                'name' => 'last_changed_at_display',
                'label' => 'Last changed',
                'fieldValue' => optional($item->last_changed_at)->toIso8601String(),
                'disabled' => true,
            ])

            @if (filled($item->last_error))
                @formField('input', [
                    'name' => 'last_error_display',
                    'label' => 'Last error',
                    'fieldValue' => $item->last_error,
                    'disabled' => true,
                    'type' => 'textarea',
                    'rows' => 3,
                ])
            @endif
        </a17-fieldset>
    @endif

    @if ($item->exists && $item->last_checked_at !== null)
        <a17-fieldset title="Last safety check" id="sri-safety" :open="true">
            @formField('input', [
                'name' => 'last_check_safe_display',
                'label' => 'Verdict',
                'fieldValue' => $item->last_check_safe ? 'Safe' : 'Unsafe — change blocked',
                'disabled' => true,
            ])

            @formField('input', [
                'name' => 'last_check_message_display',
                'label' => 'Message',
                'fieldValue' => $item->last_check_message ?? '',
                'disabled' => true,
                'type' => 'textarea',
                'rows' => 3,
            ])

            @formField('input', [
                'name' => 'last_checked_at_display',
                'label' => 'Checked at',
                'fieldValue' => $item->last_checked_at->toIso8601String(),
                'disabled' => true,
            ])
        </a17-fieldset>
    @endif

    @if ($item->exists && $item->status === \A17\TwillSecurityHeaders\Models\SriAsset::STATUS_PENDING_REVIEW)
        <a17-fieldset title="Pending review" id="sri-pending" :open="true">
            <div style="margin-bottom: 0.5rem; color: #c64545;">
                A new upstream version was fetched but the safety checker blocked the promote.
                The previously-known-safe file is still being served.
            </div>

            @formField('input', [
                'name' => 'pending_hash_display',
                'label' => 'Pending integrity hash',
                'fieldValue' => $item->pending_hash ?? '',
                'disabled' => true,
            ])

            @formField('input', [
                'name' => 'pending_path_display',
                'label' => 'Pending stored path',
                'fieldValue' => $item->pending_path ?? '',
                'disabled' => true,
            ])
        </a17-fieldset>
    @endif
@stop
