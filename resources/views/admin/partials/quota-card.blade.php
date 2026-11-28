{{--
    One storage or transfer figure: "used of limit (percent)", a progress bar and, for storage, the
    source/generated split. Variable: $card (Core45\VideoCore\Data\QuotaCard).
--}}
@php($quotaPercent = max(0, min(100, $card->percentUsed)))
{{ __('videocore::common.quota.used_of', ['used' => \Core45\VideoCore\Support\ByteFormatter::format($card->usedBytes), 'limit' => \Core45\VideoCore\Support\ByteFormatter::format($card->limitBytes)]) }}
({{ __('videocore::common.quota.percent', ['percent' => $card->percentUsed]) }})
@if($card->purchasedBytes > 0)
    <small class="text-muted">{{ __('videocore::common.quota.purchased', ['bytes' => \Core45\VideoCore\Support\ByteFormatter::format($card->purchasedBytes)]) }}</small>
@endif
<div class="progress mt-1">
    <div class="progress-bar {{ $quotaPercent >= 90 ? 'bg-danger' : ($quotaPercent >= 75 ? 'bg-warning' : 'bg-success') }}"
         role="progressbar" style="width: {{ $quotaPercent }}%"
         aria-valuenow="{{ $quotaPercent }}" aria-valuemin="0" aria-valuemax="100"></div>
</div>
@if($card->usedSourceBytes !== null && $card->usedGeneratedBytes !== null)
    <small class="text-muted">{{ __('videocore::common.quota.storage_split', ['source' => \Core45\VideoCore\Support\ByteFormatter::format($card->usedSourceBytes), 'generated' => \Core45\VideoCore\Support\ByteFormatter::format($card->usedGeneratedBytes)]) }}</small>
@endif
