{{--
    Storage and transfer of the current billing period. Variable: $account (Core45\VideoCore\Data\Account).
    Renders nothing for an account without a current billing period.
--}}
@php($quotaCards = array_filter(['storage' => $account->storage, 'transfer' => $account->transfer]))
@if($quotaCards !== [])
    <div style="display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr));">
        @foreach($quotaCards as $quotaKey => $quotaCard)
            @php($quotaPercent = max(0, min(100, $quotaCard->percentUsed)))
            <x-filament::section :heading="__('videocore::common.quota.labels.'.$quotaKey)" compact>
                <p>
                    {{ __('videocore::common.quota.used_of', ['used' => \Core45\VideoCore\Support\ByteFormatter::format($quotaCard->usedBytes), 'limit' => \Core45\VideoCore\Support\ByteFormatter::format($quotaCard->limitBytes)]) }}
                    ({{ __('videocore::common.quota.percent', ['percent' => $quotaCard->percentUsed]) }})
                </p>
                <div role="progressbar" aria-valuenow="{{ $quotaPercent }}" aria-valuemin="0" aria-valuemax="100"
                     style="height: 0.5rem; border-radius: 9999px; background: rgba(127, 127, 127, 0.2); overflow: hidden; margin-top: 0.25rem;">
                    <div style="height: 100%; width: {{ $quotaPercent }}%; background: {{ $quotaPercent >= 90 ? 'var(--danger-500)' : ($quotaPercent >= 75 ? 'var(--warning-500)' : 'var(--success-500)') }};"></div>
                </div>
                @if($quotaCard->purchasedBytes > 0)
                    <p style="opacity: 0.7; font-size: 0.875rem;">{{ __('videocore::common.quota.purchased', ['bytes' => \Core45\VideoCore\Support\ByteFormatter::format($quotaCard->purchasedBytes)]) }}</p>
                @endif
                @if($quotaCard->usedSourceBytes !== null && $quotaCard->usedGeneratedBytes !== null)
                    <p style="opacity: 0.7; font-size: 0.875rem;">{{ __('videocore::common.quota.storage_split', ['source' => \Core45\VideoCore\Support\ByteFormatter::format($quotaCard->usedSourceBytes), 'generated' => \Core45\VideoCore\Support\ByteFormatter::format($quotaCard->usedGeneratedBytes)]) }}</p>
                @endif
            </x-filament::section>
        @endforeach
    </div>
@endif
