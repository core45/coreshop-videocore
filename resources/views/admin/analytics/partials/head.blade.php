{{--
    Top of every analytics page: tabs, filter bar, then either the failure or the range and coverage notices.
    Variables: the page's own ($query, $failure, $routeName, $section, $bar, $videos) and $meta (the loaded report or overview, or null).
--}}
@include('videocore::admin.analytics.partials.nav')
@include('videocore::admin.analytics.partials.filters', ['maxVideos' => $maxVideos ?? \Core45\VideoCore\Analytics\AnalyticsQuery::MAX_RETENTION_VIDEOS])
@if($failure)
    @include('videocore::admin.analytics.partials.failure')
@elseif($meta)
    @include('videocore::admin.analytics.partials.notices', ['range' => $meta->range, 'coverage' => $meta->coverage])
@endif
