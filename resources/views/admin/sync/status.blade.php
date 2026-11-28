@php
    /** @var \Core45\VideoCore\Sync\SyncSnapshot $syncState */
    $syncState = app(\Core45\VideoCore\Sync\SyncStateStore::class)->snapshot();
    $syncFormat = static fn (?\Carbon\CarbonImmutable $moment): string => $moment === null
        ? __('videocore::sync.status.never')
        : $moment->timezone((string) config('app.timezone'))->format('Y-m-d H:i');
    $syncNumber = static fn (mixed $value): string => number_format((int) $value, 0, ',', ' ');
    $syncCounts = $syncState->counts;
@endphp
<div class="card mb-3" id="videocore-sync-status">
    <div class="card-body">
        <h5 class="card-title">{{ __('videocore::sync.status.title') }}</h5>
        <dl class="row mb-2">
            <dt class="col-sm-4">{{ __('videocore::sync.status.last_success') }}</dt>
            <dd class="col-sm-8">{{ $syncFormat($syncState->lastSuccessAt) }}</dd>
            <dt class="col-sm-4">{{ __('videocore::sync.status.last_full') }}</dt>
            <dd class="col-sm-8">{{ $syncFormat($syncState->lastFullAt) }}</dd>
            @if ($syncCounts !== [])
                <dt class="col-sm-4">{{ __('videocore::sync.status.last_counts') }}</dt>
                <dd class="col-sm-8">
                    {{ __('videocore::sync.status.counts_line', [
                        'created' => $syncNumber($syncCounts['created'] ?? 0),
                        'updated' => $syncNumber($syncCounts['updated'] ?? 0),
                        'tombstones' => $syncNumber($syncCounts['tombstones'] ?? 0),
                    ]) }}
                </dd>
            @endif
            @if ($syncState->lastError !== null)
                <dt class="col-sm-4 text-danger">{{ __('videocore::sync.status.last_error') }}</dt>
                <dd class="col-sm-8 text-danger">{{ $syncState->lastError }} ({{ $syncFormat($syncState->lastErrorAt) }})</dd>
            @endif
        </dl>
        @if (Route::has('admin.videocore.sync.run') && ! Gate::denies((string) config('videocore.permissions.manage')))
            <form method="POST" action="{{ route('admin.videocore.sync.run') }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-primary">{{ __('videocore::sync.status.sync_now') }}</button>
            </form>
        @endif
    </div>
</div>
