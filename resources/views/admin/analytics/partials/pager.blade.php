{{-- Pager of a paged report. Variables: $report (page, perPage, totalRows, lastPage()), $query, $routeName. Links keep every filter. --}}
@php
    $current = $report->page;
    $last = $report->lastPage();
    $from = max(1, $current - 2);
    $to = min($last, $current + 2);
    $link = fn (int $page): string => route($routeName, $query->withPage($page)->toPageQuery());
@endphp
<div class="d-flex justify-content-between align-items-center flex-wrap">
    <small class="text-muted">{{ __('videocore::analytics.pager.summary', ['page' => \Core45\VideoCore\Analytics\Format::integer($current), 'pages' => \Core45\VideoCore\Analytics\Format::integer($last), 'total' => \Core45\VideoCore\Analytics\Format::integer($report->totalRows)]) }}</small>
    <nav aria-label="{{ __('videocore::analytics.pager.label') }}">
        <ul class="pagination pagination-sm mb-0">
            <li class="page-item {{ $current <= 1 ? 'disabled' : '' }}"><a class="page-link" href="{{ $current <= 1 ? '#' : $link($current - 1) }}">{{ __('videocore::analytics.pager.previous') }}</a></li>
            @if($from > 1)
                <li class="page-item"><a class="page-link" href="{{ $link(1) }}">1</a></li>
                @if($from > 2)<li class="page-item disabled"><span class="page-link">&hellip;</span></li>@endif
            @endif
            @for($number = $from; $number <= $to; $number++)
                <li class="page-item {{ $number === $current ? 'active' : '' }}"><a class="page-link" href="{{ $link($number) }}">{{ $number }}</a></li>
            @endfor
            @if($to < $last)
                @if($to < $last - 1)<li class="page-item disabled"><span class="page-link">&hellip;</span></li>@endif
                <li class="page-item"><a class="page-link" href="{{ $link($last) }}">{{ $last }}</a></li>
            @endif
            <li class="page-item {{ $current >= $last ? 'disabled' : '' }}"><a class="page-link" href="{{ $current >= $last ? '#' : $link($current + 1) }}">{{ __('videocore::analytics.pager.next') }}</a></li>
        </ul>
    </nav>
    <div class="small">
        {{ __('videocore::analytics.pager.per_page') }}
        @foreach([25, 50, 100] as $size)
            @if($size === $report->perPage)
                <strong>{{ $size }}</strong>
            @else
                <a href="{{ route($routeName, $query->withPage(1)->withPerPage($size)->toPageQuery()) }}">{{ $size }}</a>
            @endif
        @endforeach
    </div>
</div>
