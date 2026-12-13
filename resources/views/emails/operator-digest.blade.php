@extends('emails.layouts.operator')

@section('title', __('messages.email_operator_digest_title'))

@section('badge', $date)

@section('styles')
        .content h2 {
            margin: 28px 0 8px;
            color: #111827;
            font-size: 15px;
            font-weight: 600;
        }
        .incidents {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }
        .incidents th {
            text-align: left;
            color: #6b7280;
            font-weight: 500;
            padding: 6px 8px;
            border-bottom: 1px solid #e5e7eb;
        }
        .incidents td {
            color: #1f2937;
            padding: 6px 8px;
            border-bottom: 1px solid #f3f4f6;
        }
        .incidents code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 12px;
        }
        .incidents .number {
            text-align: right;
            white-space: nowrap;
        }
        .more {
            margin: 8px 0 0 !important;
            color: #6b7280 !important;
            font-size: 13px !important;
        }
@endsection

@section('dark-styles')
            .content h2 {
                color: #f1f5f9;
            }
            .incidents th {
                color: #94a3b8;
                border-bottom-color: #334155;
            }
            .incidents td {
                color: #e2e8f0;
                border-bottom-color: #334155;
            }
            .more {
                color: #94a3b8 !important;
            }
@endsection

@section('content')
            <div class="figures">
                <div class="figure">
                    <strong>{{ $serverErrorTotal }}</strong>
                    {{ __('messages.email_operator_digest_server_errors_label') }}
                </div>
                <div class="figure">
                    <strong>{{ $taskFailureTotal }}</strong>
                    {{ __('messages.email_operator_digest_failed_tasks_label') }}
                </div>
            </div>

            @if($listedRoutes !== [])
                <h2>{{ __('messages.email_operator_digest_routes_heading') }}</h2>
                <table class="incidents">
                    <tr>
                        <th>{{ __('messages.email_operator_digest_route_column') }}</th>
                        <th class="number">{{ __('messages.email_operator_digest_status_column') }}</th>
                        <th class="number">{{ __('messages.email_operator_digest_count_column') }}</th>
                    </tr>
                    @foreach($listedRoutes as $error)
                        <tr>
                            <td><code>{{ $error['route'] }}</code></td>
                            <td class="number">{{ $error['status'] }}</td>
                            <td class="number">{{ $error['count'] }}</td>
                        </tr>
                    @endforeach
                </table>
                @if($unlistedRouteCount > 0)
                    <p class="more">{{ __('messages.email_operator_digest_more_routes', ['count' => $unlistedRouteCount]) }}</p>
                @endif
            @endif

            @if($failedTasks !== [])
                <h2>{{ __('messages.email_operator_digest_tasks_heading') }}</h2>
                <table class="incidents">
                    <tr>
                        <th>{{ __('messages.email_operator_digest_task_column') }}</th>
                        <th class="number">{{ __('messages.email_operator_digest_failures_column') }}</th>
                    </tr>
                    @foreach($failedTasks as $task => $count)
                        <tr>
                            <td><code>{{ $task }}</code></td>
                            <td class="number">{{ $count }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif

            <p style="margin-top:24px;">{{ __('messages.email_operator_digest_action') }}</p>
@endsection
