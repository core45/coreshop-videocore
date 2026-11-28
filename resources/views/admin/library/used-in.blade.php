{{--
    Every place where the shop's content refers to one video, for the video detail page:
    @includeIf('videocore::admin.library.used-in', ['videoId' => $videoId])
--}}
@php($references = app(\Core45\VideoCore\Library\UsedInScanner::class)->referencesFor((string) $videoId))
<div class="card" id="videocore-used-in">
    <div class="card-header">{{ __('videocore::library.used_in.title') }}</div>
    <div class="card-body">
        @if($references === [])
            <p class="mb-0 text-muted">{{ __('videocore::library.used_in.empty') }}</p>
        @else
            <table class="table table-bordered table-striped mb-0">
                <thead>
                    <tr>
                        <th>{{ __('videocore::library.used_in.type') }}</th>
                        <th>{{ __('videocore::library.used_in.content') }}</th>
                        <th>{{ __('videocore::library.used_in.locale') }}</th>
                        <th>{{ __('videocore::library.used_in.audience') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($references as $reference)
                        <tr>
                            <td>{{ __('videocore::library.used_in.types.'.$reference->type->value) }}</td>
                            <td>
                                @if($reference->editUrl)
                                    <a href="{{ $reference->editUrl }}">{{ $reference->title }}</a>
                                @else
                                    {{ $reference->title }}
                                @endif
                            </td>
                            <td>{{ $reference->locale ?? '–' }}</td>
                            <td>{{ __($reference->isLessonContext() ? 'videocore::library.used_in.lesson' : 'videocore::library.used_in.public') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
