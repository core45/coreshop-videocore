{{-- Variable: $f (EngagementFigures). --}}
<td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $f->capturedViews, 'type' => 'int'])</td>
<td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $f->averagePercentWatched, 'type' => 'percent', 'reason' => 'no_captured_views'])</td>
<td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $f->completionRate, 'type' => 'percent', 'reason' => 'no_captured_views'])</td>
@foreach(['reached25', 'reached50', 'reached75', 'reached100'] as $field)
    <td class="text-right">@include('videocore::admin.analytics.partials.figure', ['value' => $f->{$field}, 'type' => 'int'])</td>
@endforeach
