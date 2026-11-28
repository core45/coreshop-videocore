@extends('videocore::admin.layout')
@section('videocore-title', __('videocore::library.title'))
@section('videocore-actions')
    @includeIf('videocore::admin.uploads.button')
@endsection
@section('videocore-content')

@if(! $configured)
    <div class="alert alert-warning" role="alert">
        {{ __('videocore::library.not_configured') }}
        <a href="{{ route('admin.videocore.connection') }}">{{ __('videocore::library.open_connection') }}</a>
    </div>
@else
    @if($status->account)
        @include('videocore::admin.partials.quota-cards', ['account' => $status->account])
    @else
        <div class="alert {{ $status->state->alertClass() }}" role="alert">
            {{ __('videocore::connection.live.messages.'.$status->state->value) }}
            {{ __('videocore::library.showing_mirror') }}
            <a href="{{ route('admin.videocore.connection') }}">{{ __('videocore::library.open_connection') }}</a>
        </div>
    @endif

    @includeIf('videocore::admin.sync.status')

    @if(count($brokenReferences) > 0)
        <div class="alert alert-danger" role="alert" id="videocore-broken-references">
            <strong>{{ __('videocore::library.broken.title') }}</strong>
            <p class="mb-1">{{ __('videocore::library.broken.intro') }}</p>
            <ul class="mb-0">
                @foreach($brokenReferences as $broken)
                    @foreach($broken->references as $reference)
                        <li>
                            @if($reference->editUrl)<a href="{{ $reference->editUrl }}">{{ $reference->title }}</a>@else{{ $reference->title }}@endif
                            ({{ __('videocore::library.used_in.types.'.$reference->type->value) }}@if($reference->locale), {{ $reference->locale }}@endif):
                            {{ $broken->isMissing() ? __('videocore::library.broken.missing') : __('videocore::library.broken.state', ['state' => __('videocore::common.video_states.'.\Core45\VideoCore\Enums\VideoState::fromApi($broken->status)->value)]) }}
                        </li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>{{ __('videocore::library.list') }}</span>
            @if($syncUrl)
                <form method="POST" action="{{ $syncUrl }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary">{{ __('videocore::library.sync_now') }}</button>
                </form>
            @endif
        </div>
        <div class="card-body">
            <div class="form-inline mb-3">
                <select id="videocore-filter-state" class="form-control form-control-sm mr-3">
                    <option value="">{{ __('videocore::library.filters.all_states') }}</option>
                    @foreach($stateFilters as $stateFilter)
                        <option value="{{ $stateFilter->value }}">{{ __('videocore::common.video_states.'.$stateFilter->value) }}</option>
                    @endforeach
                </select>
                <div class="form-check mr-3">
                    <input type="checkbox" class="form-check-input" id="videocore-filter-unused">
                    <label class="form-check-label" for="videocore-filter-unused">{{ __('videocore::library.filters.unused') }}</label>
                </div>
                <div class="form-check">
                    <input type="checkbox" class="form-check-input" id="videocore-filter-deleted">
                    <label class="form-check-label" for="videocore-filter-deleted">{{ __('videocore::library.filters.deleted') }}</label>
                </div>
            </div>

            <table class="table table-bordered table-striped table-hover datatable datatable-VideoCoreLibrary" style="width: 100%">
                <thead>
                    <tr>
                        <th style="width: 90px">{{ __('videocore::library.columns.poster') }}</th>
                        <th>{{ __('videocore::library.columns.title') }}</th>
                        <th>{{ __('videocore::library.columns.state') }}</th>
                        <th>{{ __('videocore::library.columns.length') }}</th>
                        <th>{{ __('videocore::library.columns.size') }}</th>
                        <th>{{ __('videocore::library.columns.protection') }}</th>
                        <th>{{ __('videocore::library.columns.used_in') }}</th>
                        <th>{{ __('videocore::library.columns.updated') }}</th>
                    </tr>
                </thead>
            </table>
        </div>
    </div>
@endif

@endsection

@section('scripts')
@parent
@if($configured)
<script>
    $(function () {
        let table = $('.datatable-VideoCoreLibrary').DataTable({
            processing: true,
            serverSide: true,
            retrieve: true,
            searchDelay: 400,
            pageLength: 25,
            lengthMenu: [10, 25, 50, 100],
            ajax: {
                url: @json(route('admin.videocore.library.data')),
                data: function (d) {
                    d.state = $('#videocore-filter-state').val()
                    d.unused = $('#videocore-filter-unused').is(':checked') ? 1 : 0
                    d.deleted = $('#videocore-filter-deleted').is(':checked') ? 1 : 0
                }
            },
            columns: [
                { data: 'poster', name: 'poster', orderable: false, searchable: false },
                { data: 'title', name: 'title' },
                { data: 'state', name: 'state' },
                { data: 'duration', name: 'duration_seconds', searchable: false },
                { data: 'size', name: 'source_bytes', searchable: false },
                { data: 'protection', name: 'require_signed_embed', searchable: false },
                { data: 'used_in', name: 'used_in', orderable: false, searchable: false },
                { data: 'updated', name: 'remote_updated_at', searchable: false }
            ],
            order: [[7, 'desc']]
        })

        $('#videocore-filter-state, #videocore-filter-unused, #videocore-filter-deleted').on('change', function () {
            table.draw()
        })
    })
</script>
@endif
@endsection
