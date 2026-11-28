{{--
    The analytics page (Core45\VideoCore\Filament\Pages\AnalyticsPage): section tabs, the filter bar, then the
    section's figures. Charts are Core45\VideoCore\Filament\Widgets\AnalyticsChart, keyed by the filters.
--}}
@php
    $section = $this->currentSection();
    $query = $this->query();
    $report = $this->report();
    $failure = $report['failure'];
    $data = $report['data'];
    $cell = 'padding: 0.5rem 0.75rem; border-bottom: 1px solid rgba(127, 127, 127, 0.2); text-align: end; white-space: nowrap;';
    $first = 'padding: 0.5rem 0.75rem; border-bottom: 1px solid rgba(127, 127, 127, 0.2); text-align: start;';
    $figure = 'videocore::admin.analytics.partials.figure';
    $chartKey = 'videocore-chart-'.$section.'-'.md5(json_encode($query->toPageQuery()) ?: '');
@endphp
<x-filament-panels::page>
    <x-filament::tabs>
        @foreach(\Core45\VideoCore\Filament\Pages\AnalyticsPage::SECTIONS as $tab)
            <x-filament::tabs.item :active="$section === $tab" wire:click="$set('section', '{{ $tab }}')">
                {{ __('videocore::analytics.nav.'.$tab) }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    <x-filament::section>
        <div style="display: flex; flex-wrap: wrap; gap: 1rem; align-items: flex-end;">
            <label style="display: grid; gap: 0.25rem;">
                <span>{{ __('videocore::analytics.filters.range') }}</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="range">
                        @foreach(\Core45\VideoCore\Analytics\AnalyticsQuery::PRESETS as $preset)
                            <option value="{{ $preset }}">{{ __('videocore::analytics.filters.presets.'.$preset) }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            @if($range === 'custom')
                <label style="display: grid; gap: 0.25rem;">
                    <span>{{ __('videocore::analytics.filters.from') }}</span>
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live.debounce.500ms="from" /></x-filament::input.wrapper>
                </label>
                <label style="display: grid; gap: 0.25rem;">
                    <span>{{ __('videocore::analytics.filters.to') }}</span>
                    <x-filament::input.wrapper><x-filament::input type="date" wire:model.live.debounce.500ms="to" /></x-filament::input.wrapper>
                </label>
            @endif
            @if($section === 'retention')
                <label style="display: grid; gap: 0.25rem; min-width: 16rem;">
                    <span>{{ __('videocore::analytics.filters.videos_multi', ['max' => \Core45\VideoCore\Analytics\AnalyticsQuery::MAX_RETENTION_VIDEOS]) }}</span>
                    <x-filament::input.wrapper>
                        <select multiple wire:model.live="videoIds" class="fi-select-input" size="4">
                            @foreach($this->videoChoices() as $id => $title)
                                <option value="{{ $id }}">{{ $title }}</option>
                            @endforeach
                        </select>
                    </x-filament::input.wrapper>
                </label>
            @elseif($section === 'bandwidth')
                <p style="opacity: 0.7; max-width: 28rem;">{{ __('videocore::analytics.bandwidth.no_per_video') }}</p>
            @else
                <label style="display: grid; gap: 0.25rem;">
                    <span>{{ __('videocore::analytics.filters.video') }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="videoId">
                            <option value="">{{ __('videocore::analytics.filters.all_videos') }}</option>
                            @foreach($this->videoChoices() as $id => $title)
                                <option value="{{ $id }}">{{ $title }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            @endif
            @if(in_array($section, ['dates', 'bandwidth'], true))
                <label style="display: grid; gap: 0.25rem;">
                    <span>{{ __('videocore::analytics.filters.by') }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="by">
                            <option value="">{{ __('videocore::analytics.filters.by_default') }}</option>
                            @foreach($section === 'dates' ? ['day', 'week', 'month'] : ['day', 'month'] as $value)
                                <option value="{{ $value }}">{{ __('videocore::analytics.filters.by_values.'.$value) }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>
            @endif
            <x-filament::button color="gray" icon="heroicon-o-arrow-path" wire:click="refreshFigures">{{ __('videocore::analytics.filters.refresh') }}</x-filament::button>
        </div>
    </x-filament::section>

    @if($failure)
        <x-filament::section>
            <p role="alert">
                {{ __('videocore::analytics.failure.'.$failure->kind) }}
                @if($failure->kind === 'rate_limited' && $failure->retryAfterSeconds !== null)
                    {{ __('videocore::analytics.failure.retry_after', ['seconds' => $failure->retryAfterSeconds]) }}
                @endif
            </p>
            @foreach($failure->fieldErrors as $messages)
                @foreach($messages as $message)
                    <p style="font-size: 0.875rem;">{{ $message }}</p>
                @endforeach
            @endforeach
            @if($failure->requestId)
                <p style="opacity: 0.7; font-size: 0.875rem;">{{ __('videocore::analytics.failure.request_id', ['id' => $failure->requestId]) }}</p>
            @endif
        </x-filament::section>
    @else
        @php($meta = $data['overview'] ?? $data['report'] ?? null)
        @if($meta)
            <p style="opacity: 0.7;">
                {{ __('videocore::analytics.notices.range', ['from' => $meta->range->from, 'to' => $meta->range->to]) }}
                @if($meta->coverage->updatedAt)
                    &middot; {{ __('videocore::analytics.notices.updated_at', ['time' => $meta->coverage->updatedAt->timezone((string) config('app.timezone'))->format('d.m.Y H:i')]) }}
                @endif
            </p>
            @if($meta->range->adjusted)
                <p>{{ __('videocore::analytics.notices.adjusted') }}</p>
            @endif
            @if($meta->coverage->startsBeforeCapture)
                <p style="color: var(--warning-600);">{{ __('videocore::analytics.notices.starts_before_capture', ['date' => $meta->coverage->captureStartedOn ?? '']) }}</p>
            @endif
            @if($meta->coverage->uniqueViewersPartial)
                <p style="color: var(--warning-600);">{{ __('videocore::analytics.notices.unique_viewers_partial', ['date' => $meta->coverage->uniqueViewersFrom ?? '']) }}</p>
            @endif
        @endif

        @include('videocore::filament.partials.analytics.'.$section, compact('data', 'query', 'cell', 'first', 'figure', 'chartKey'))
    @endif
</x-filament-panels::page>
