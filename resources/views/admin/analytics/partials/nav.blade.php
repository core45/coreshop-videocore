{{-- Tabs between the analytics pages. Variables: $query (AnalyticsQuery), $section (string). --}}
@php
    $navItems = [
        'index' => 'overview', 'videos' => 'videos', 'engagement' => 'engagement', 'retention' => 'retention',
        'regions' => 'regions', 'devices' => 'devices', 'sources' => 'sources', 'dates' => 'dates', 'bandwidth' => 'bandwidth',
    ];
    $keepKeys = in_array($section, ['retention', 'bandwidth'], true) ? ['range', 'from', 'to'] : ['range', 'from', 'to', 'video_id'];
    $navParams = \Illuminate\Support\Arr::only($query->toPageQuery(), $keepKeys);
@endphp
<ul class="nav nav-tabs mb-3">
    @foreach($navItems as $routeKey => $labelKey)
        @if($routeKey === 'bandwidth' || $routeKey === 'retention')
            @php($params = \Illuminate\Support\Arr::only($navParams, ['range', 'from', 'to']))
        @else
            @php($params = $navParams)
        @endif
        <li class="nav-item">
            <a class="nav-link {{ $section === $routeKey ? 'active' : '' }}" href="{{ route('admin.videocore.analytics.'.$routeKey, $params) }}">{{ __('videocore::analytics.nav.'.$labelKey) }}</a>
        </li>
    @endforeach
</ul>
