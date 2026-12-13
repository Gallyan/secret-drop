[{{ $date }}] {!! __('messages.email_operator_digest_title') !!}

{!! __('messages.email_operator_digest_server_errors_label') !!}: {{ $serverErrorTotal }}
{!! __('messages.email_operator_digest_failed_tasks_label') !!}: {{ $taskFailureTotal }}
@if($listedRoutes !== [])

{!! __('messages.email_operator_digest_routes_heading') !!}
@foreach($listedRoutes as $error)
- {!! $error['route'] !!} ({{ $error['status'] }}): {{ $error['count'] }}
@endforeach
@if($unlistedRouteCount > 0)
{!! __('messages.email_operator_digest_more_routes', ['count' => $unlistedRouteCount]) !!}
@endif
@endif
@if($failedTasks !== [])

{!! __('messages.email_operator_digest_tasks_heading') !!}
@foreach($failedTasks as $task => $count)
- {!! $task !!}: {{ $count }}
@endforeach
@endif

{!! __('messages.email_operator_digest_action') !!}

--
{!! __('messages.email_footer', ['app' => config('app.name')]) !!}
