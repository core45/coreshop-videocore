@extends('videocore::admin.layout')
@section('videocore-title', __('videocore::connection.title'))
@section('videocore-content')

<div class="card">
    <div class="card-body">
        <p>{{ __('videocore::connection.intro') }}</p>
        <table class="table table-bordered table-striped">
            <thead>
                <tr>
                    <th>{{ __('videocore::connection.setting') }}</th>
                    <th>{{ __('videocore::connection.status') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($checks as $key => $isConfigured)
                    <tr>
                        <td>{{ __('videocore::connection.settings.'.$key) }}</td>
                        <td>
                            @if($isConfigured)
                                <span class="badge badge-success">{{ __('videocore::connection.configured') }}</span>
                            @else
                                <span class="badge badge-danger">{{ __('videocore::connection.missing') }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if(! $checks['embed_secret'])
            <p class="help-block mb-0">{{ __('videocore::connection.embed_secret_hint') }}</p>
        @endif
    </div>
</div>

{{-- Live API status: one GET /account through VideoCoreApi (cached; "Check again" bypasses the cache). --}}
<div class="card" id="videocore-live-status">
    <div class="card-header">{{ __('videocore::connection.live_status') }}</div>
    <div class="card-body">
        <div class="alert {{ $status->state->alertClass() }}" role="alert">
            <p class="mb-0">{{ __('videocore::connection.live.messages.'.$status->state->value) }}
                @if($status->retryAfterSeconds !== null)
                    {{ __('videocore::connection.live.retry_after', ['seconds' => $status->retryAfterSeconds]) }}
                @endif
            </p>
            @if($status->state === \Core45\VideoCore\Support\ConnectionState::UnexpectedError || $status->state === \Core45\VideoCore\Support\ConnectionState::UsageUnavailable)
                <small class="d-block mt-1">
                    @if($status->httpStatus !== null)
                        {{ __('videocore::connection.live.http_error', ['status' => $status->httpStatus, 'reason' => $status->reason]) }}
                    @endif
                    @if($status->requestId)
                        &middot; {{ __('videocore::connection.live.request_id', ['id' => $status->requestId]) }}
                    @endif
                </small>
            @elseif($status->requestId)
                <small class="d-block mt-1">{{ __('videocore::connection.live.request_id', ['id' => $status->requestId]) }}</small>
            @endif
        </div>

        @if($status->account)
            @php($account = $status->account)
            <table class="table table-bordered table-striped">
                <tbody>
                    <tr>
                        <th style="width: 220px">{{ __('videocore::connection.live.labels.account') }}</th>
                        <td>{{ $account->accountName }}</td>
                    </tr>
                    <tr>
                        <th>{{ __('videocore::connection.live.labels.api_key') }}</th>
                        <td>{{ $account->apiKeyName }}</td>
                    </tr>
                    <tr>
                        <th>{{ __('videocore::connection.live.labels.plan') }}</th>
                        <td>{{ $account->planName ?? __('videocore::connection.live.no_plan') }}</td>
                    </tr>
                    <tr>
                        <th>{{ __('videocore::connection.live.labels.entitlement') }}</th>
                        <td>
                            @if($account->entitlement === \Core45\VideoCore\Enums\EntitlementState::Unknown)
                                {{ __('videocore::common.entitlement.unknown', ['code' => $account->entitlementCode]) }}
                            @else
                                {{ __('videocore::common.entitlement.'.$account->entitlementCode) }}
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th>{{ __('videocore::connection.live.labels.uploads') }}</th>
                        <td>{{ $account->uploadsAllowed ? __('videocore::connection.live.uploads_allowed') : __('videocore::connection.live.uploads_blocked') }}</td>
                    </tr>
                    <tr>
                        <th>{{ __('videocore::connection.live.labels.period') }}</th>
                        <td>
                            @if($account->periodStartsAt && $account->periodEndsAt)
                                {{ $account->periodStartsAt->timezone((string) config('app.timezone'))->format('d.m.Y') }} &ndash; {{ $account->periodEndsAt->timezone((string) config('app.timezone'))->format('d.m.Y') }}
                            @else
                                {{ __('videocore::common.quota.no_figures') }}
                            @endif
                        </td>
                    </tr>
                    @foreach(['storage' => $account->storage, 'transfer' => $account->transfer] as $cardKey => $card)
                        @if($card)
                            <tr>
                                <th>{{ __('videocore::common.quota.labels.'.$cardKey) }}</th>
                                <td>@include('videocore::admin.partials.quota-card', ['card' => $card])</td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="form-group mb-0">
            @can(config('videocore.permissions.manage'))
                <form method="POST" action="{{ route('admin.videocore.connection.check') }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-primary">{{ __('videocore::connection.live.check_again') }}</button>
                </form>
            @endcan
            @if($actionUrl)
                <a class="btn btn-outline-secondary" href="{{ $actionUrl }}" target="_blank" rel="noopener noreferrer">{{ $status->actionLabel ?? __('videocore::connection.live.open_panel') }}</a>
            @elseif($panelUrl && $status->account)
                <a class="btn btn-outline-secondary" href="{{ $panelUrl }}" target="_blank" rel="noopener noreferrer">{{ __('videocore::connection.live.open_panel') }}</a>
            @endif
        </div>
    </div>
</div>

@endsection
