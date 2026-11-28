{{--
    The connection page (Core45\VideoCore\Filament\Pages\ConnectionPage): settings set or missing, the live
    account check, the account and plan, and the doctor results once they were asked for.
--}}
@php
    $status = $this->status();
    $account = $this->account();
    $panelLink = $this->panelLink();
    $row = 'padding: 0.5rem 0.75rem; border-bottom: 1px solid rgba(127, 127, 127, 0.2); text-align: start; vertical-align: top;';
    $stateColor = match ($status->state) {
        \Core45\VideoCore\Support\ConnectionState::Connected => 'success',
        \Core45\VideoCore\Support\ConnectionState::BillingInactive,
        \Core45\VideoCore\Support\ConnectionState::RateLimited,
        \Core45\VideoCore\Support\ConnectionState::Maintenance,
        \Core45\VideoCore\Support\ConnectionState::UsageUnavailable,
        \Core45\VideoCore\Support\ConnectionState::Unreachable => 'warning',
        default => 'danger',
    };
@endphp
<x-filament-panels::page>
    <x-filament::section :heading="__('videocore::connection.title')" :description="__('videocore::connection.intro')">
        <table style="width: 100%; border-collapse: collapse;">
            <thead>
                <tr>
                    <th style="{{ $row }}">{{ __('videocore::connection.setting') }}</th>
                    <th style="{{ $row }}">{{ __('videocore::connection.status') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($this->settings() as $key => $isConfigured)
                    <tr>
                        <td style="{{ $row }}">{{ __('videocore::connection.settings.'.$key) }}</td>
                        <td style="{{ $row }}">
                            <x-filament::badge :color="$isConfigured ? 'success' : 'danger'" style="display: inline-flex;">
                                {{ $isConfigured ? __('videocore::connection.configured') : __('videocore::connection.missing') }}
                            </x-filament::badge>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if(! $this->settings()['embed_secret'])
            <p style="opacity: 0.7; margin-top: 0.5rem;">{{ __('videocore::connection.embed_secret_hint') }}</p>
        @endif
    </x-filament::section>

    <x-filament::section :heading="__('videocore::connection.live_status')">
        <p>
            <x-filament::badge :color="$stateColor" style="display: inline-flex;">{{ __('videocore::connection.live.messages.'.$status->state->value) }}</x-filament::badge>
            @if($status->retryAfterSeconds !== null)
                {{ __('videocore::connection.live.retry_after', ['seconds' => $status->retryAfterSeconds]) }}
            @endif
        </p>
        @if($status->httpStatus !== null && ($status->state === \Core45\VideoCore\Support\ConnectionState::UnexpectedError || $status->state === \Core45\VideoCore\Support\ConnectionState::UsageUnavailable))
            <p style="opacity: 0.7; font-size: 0.875rem;">{{ __('videocore::connection.live.http_error', ['status' => $status->httpStatus, 'reason' => $status->reason]) }}</p>
        @endif
        @if($status->requestId)
            <p style="opacity: 0.7; font-size: 0.875rem;">{{ __('videocore::connection.live.request_id', ['id' => $status->requestId]) }}</p>
        @endif

        @if($account)
            <table style="width: 100%; border-collapse: collapse; margin-top: 1rem;">
                <tbody>
                    <tr><th style="{{ $row }}">{{ __('videocore::connection.live.labels.account') }}</th><td style="{{ $row }}">{{ $account->accountName }}</td></tr>
                    <tr><th style="{{ $row }}">{{ __('videocore::connection.live.labels.api_key') }}</th><td style="{{ $row }}">{{ $account->apiKeyName }}</td></tr>
                    <tr><th style="{{ $row }}">{{ __('videocore::connection.live.labels.plan') }}</th><td style="{{ $row }}">{{ $account->planName ?? __('videocore::connection.live.no_plan') }}</td></tr>
                    <tr>
                        <th style="{{ $row }}">{{ __('videocore::connection.live.labels.entitlement') }}</th>
                        <td style="{{ $row }}">
                            @if($account->entitlement === \Core45\VideoCore\Enums\EntitlementState::Unknown)
                                {{ __('videocore::common.entitlement.unknown', ['code' => $account->entitlementCode]) }}
                            @else
                                {{ __('videocore::common.entitlement.'.$account->entitlementCode) }}
                            @endif
                        </td>
                    </tr>
                    <tr><th style="{{ $row }}">{{ __('videocore::connection.live.labels.uploads') }}</th><td style="{{ $row }}">{{ $account->uploadsAllowed ? __('videocore::connection.live.uploads_allowed') : __('videocore::connection.live.uploads_blocked') }}</td></tr>
                    <tr>
                        <th style="{{ $row }}">{{ __('videocore::connection.live.labels.period') }}</th>
                        <td style="{{ $row }}">
                            @if($account->periodStartsAt && $account->periodEndsAt)
                                {{ $account->periodStartsAt->timezone((string) config('app.timezone'))->format('d.m.Y') }} &ndash; {{ $account->periodEndsAt->timezone((string) config('app.timezone'))->format('d.m.Y') }}
                            @else
                                {{ __('videocore::common.quota.no_figures') }}
                            @endif
                        </td>
                    </tr>
                </tbody>
            </table>
            <div style="margin-top: 1rem;">
                @include('videocore::filament.partials.quota-cards', ['account' => $account])
            </div>
        @endif

        @if($panelLink)
            <p style="margin-top: 1rem;">
                <x-filament::link :href="$panelLink['url']" target="_blank" rel="noopener noreferrer" icon="heroicon-o-arrow-top-right-on-square">{{ $panelLink['label'] }}</x-filament::link>
            </p>
        @endif
    </x-filament::section>

    @if($doctorResults !== [])
        <x-filament::section :heading="__('videocore::filament.connection.doctor_heading')">
            <table style="width: 100%; border-collapse: collapse;">
                <tbody>
                    @foreach($doctorResults as $result)
                        <tr>
                            <td style="{{ $row }}">
                                <x-filament::badge :color="match ($result['status']) { 'OK' => 'success', 'WARN' => 'warning', 'FAIL' => 'danger', default => 'gray' }" style="display: inline-flex;">{{ $result['status'] }}</x-filament::badge>
                            </td>
                            <th style="{{ $row }}">{{ $result['label'] }}</th>
                            <td style="{{ $row }}">{{ $result['detail'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>
    @endif
</x-filament-panels::page>
