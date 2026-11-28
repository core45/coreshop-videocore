{{-- The eight metric cells of a row. Variable: $m (AnalyticsMetrics). --}}
<td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $m->impressions, 'type' => 'int'])</td>
<td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $m->views, 'type' => 'int'])</td>
<td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $m->uniqueViewers, 'type' => 'int', 'reason' => 'unique_viewers'])</td>
<td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $m->watchedSeconds, 'type' => 'duration'])</td>
<td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $m->averageWatchedSeconds, 'type' => 'duration', 'reason' => 'no_views'])</td>
<td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $m->averagePercentWatched, 'type' => 'percent', 'reason' => 'no_views'])</td>
<td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $m->completionRate, 'type' => 'percent', 'reason' => 'no_views'])</td>
<td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $m->playRate, 'type' => 'percent', 'reason' => 'no_impressions'])</td>
