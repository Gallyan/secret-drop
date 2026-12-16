[{{ $occurredAt }} UTC] {!! __('messages.email_server_error_alert_title') !!}

{!! __('messages.email_operator_digest_status_column') !!}: {{ $status }}
{!! __('messages.email_operator_digest_route_column') !!}: {!! $route !!}

{!! __('messages.email_operator_digest_action') !!}
{!! __('messages.email_server_error_alert_throttle', ['minutes' => $throttleMinutes]) !!}

--
{!! __('messages.email_footer', ['app' => config('app.name')]) !!}
