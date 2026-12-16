@extends('emails.layouts.operator')

@section('title', __('messages.email_server_error_alert_title'))

@section('badge', $occurredAt.' UTC')

@section('styles')
        .incident code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 13px;
        }
        .note {
            color: #6b7280 !important;
            font-size: 13px !important;
        }
@endsection

@section('dark-styles')
            .note {
                color: #94a3b8 !important;
            }
@endsection

@section('content')
            <div class="figures">
                <div class="figure">
                    <strong>{{ $status }}</strong>
                    {{ __('messages.email_operator_digest_status_column') }}
                </div>
                <div class="figure incident">
                    <strong><code>{{ $route }}</code></strong>
                    {{ __('messages.email_operator_digest_route_column') }}
                </div>
            </div>

            <p>{{ __('messages.email_operator_digest_action') }}</p>
            <p class="note">{{ __('messages.email_server_error_alert_throttle', ['minutes' => $throttleMinutes]) }}</p>
@endsection
