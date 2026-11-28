{{-- The eight metric cells of a row. Variables: $m (AnalyticsMetrics), $cell, $figure. --}}
<td style="{{ $cell }}">@include($figure, ['value' => $m->impressions, 'type' => 'int'])</td>
<td style="{{ $cell }}">@include($figure, ['value' => $m->views, 'type' => 'int'])</td>
<td style="{{ $cell }}">@include($figure, ['value' => $m->uniqueViewers, 'type' => 'int', 'reason' => 'unique_viewers'])</td>
<td style="{{ $cell }}">@include($figure, ['value' => $m->watchedSeconds, 'type' => 'duration'])</td>
<td style="{{ $cell }}">@include($figure, ['value' => $m->averageWatchedSeconds, 'type' => 'duration', 'reason' => 'no_views'])</td>
<td style="{{ $cell }}">@include($figure, ['value' => $m->averagePercentWatched, 'type' => 'percent', 'reason' => 'no_views'])</td>
<td style="{{ $cell }}">@include($figure, ['value' => $m->completionRate, 'type' => 'percent', 'reason' => 'no_views'])</td>
<td style="{{ $cell }}">@include($figure, ['value' => $m->playRate, 'type' => 'percent', 'reason' => 'no_impressions'])</td>
