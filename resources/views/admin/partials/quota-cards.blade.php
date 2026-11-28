{{--
    Storage and transfer side by side, for pages that show the quota on its own. Variable: $account
    (Core45\VideoCore\Data\Account). Renders nothing for an account without a current billing period.
--}}
<div class="row">
    @foreach(['storage' => $account->storage, 'transfer' => $account->transfer] as $quotaKey => $quotaCard)
        @if($quotaCard)
            <div class="col-md-6 mb-3">
                <div class="card h-100">
                    <div class="card-header">{{ __('videocore::common.quota.labels.'.$quotaKey) }}</div>
                    <div class="card-body">
                        @include('videocore::admin.partials.quota-card', ['card' => $quotaCard])
                    </div>
                </div>
            </div>
        @endif
    @endforeach
</div>
