@extends('emails.layouts.operator')

@section('title', __('messages.email_storage_quota_title'))

@section('badge', $levelLabel)

@section('styles')
        .gauge {
            text-align: center;
            margin: 8px 0;
        }
        .gauge-value {
            display: block;
            font-size: 40px;
            font-weight: 700;
            letter-spacing: -0.03em;
            color: {{ $gaugeColor }};
        }
        .gauge-label {
            display: block;
            color: #6b7280;
            font-size: 13px;
            margin-top: 2px;
        }
@endsection

@section('dark-styles')
            .gauge-value {
                color: {{ $gaugeDarkColor }};
            }
            .gauge-label {
                color: #94a3b8;
            }
@endsection

@section('content')
            <div class="gauge">
                <span class="gauge-value">{{ $percent }}%</span>
                <span class="gauge-label">{{ __('messages.email_storage_quota_gauge_label') }}</span>
            </div>

            <div class="figures">
                <div class="figure">
                    <strong>{{ $used }}</strong>
                    {{ __('messages.email_storage_quota_used_label') }}
                </div>
                <div class="figure">
                    <strong>{{ $total }}</strong>
                    {{ __('messages.email_storage_quota_total_label') }}
                </div>
            </div>

            <div class="warning">
                <p>{{ __('messages.email_storage_quota_consequence') }}</p>
            </div>

            <p style="margin-top:24px;">{{ __('messages.email_storage_quota_action') }}</p>
@endsection
