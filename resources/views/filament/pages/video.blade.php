{{--
    One video (Core45\VideoCore\Filament\Pages\VideoPage). The header actions edit details, player options and
    protection, and hold the danger zone; the rules section has its own actions.
--}}
<x-filament-panels::page>
    @php($video = $this->snapshot())
    @if($video)
        <div @if($this->shouldPoll()) wire:poll.{{ \Core45\VideoCore\Filament\Pages\VideoPage::POLL_SECONDS }}s @endif style="display: grid; gap: 1.5rem;">
            @if($this->loaded()->notice)
                <x-filament::section>
                    <p>{{ __('videocore::videos.offline_notice', ['reason' => $this->loaded()->notice]) }}</p>
                    <p>{{ __('videocore::videos.offline_readonly') }}</p>
                </x-filament::section>
            @elseif($video->isDeleted())
                <x-filament::section><p>{{ __('videocore::videos.deleted_notice') }}</p></x-filament::section>
            @elseif(! $this->isEditable())
                <x-filament::section><p>{{ __('videocore::videos.no_access_to_change') }}</p></x-filament::section>
            @endif

            <x-filament::section>
                <div style="display: flex; flex-wrap: wrap; gap: 1.5rem; align-items: flex-start;">
                    @if($this->posterUrl())
                        <img src="{{ $this->posterUrl() }}" alt="{{ __('videocore::library.poster_alt', ['title' => $video->displayTitle()]) }}" style="width: 16rem; max-width: 100%; border-radius: 0.5rem;" loading="lazy">
                    @else
                        <div style="width: 16rem; max-width: 100%; aspect-ratio: 16 / 9; border-radius: 0.5rem; background: rgba(127, 127, 127, 0.15); display: flex; align-items: center; justify-content: center;">{{ __('videocore::videos.header.no_poster') }}</div>
                    @endif
                    <dl style="display: grid; grid-template-columns: max-content 1fr; gap: 0.25rem 1rem;">
                        <dt>{{ __('videocore::videos.header.state') }}</dt>
                        <dd>
                            <x-filament::badge :color="\Core45\VideoCore\Filament\Support\StateColor::for($video->state)" style="display: inline-flex;">
                                {{ __('videocore::common.video_states.'.$video->state->value) }}
                            </x-filament::badge>
                            @if($this->shouldPoll())
                                <span style="opacity: 0.7; font-size: 0.875rem;">{{ __('videocore::videos.header.refreshing') }}</span>
                            @endif
                        </dd>
                        @if($video->isFailed() && $video->failureReason)
                            <dt>{{ __('videocore::videos.header.failure_reason') }}</dt>
                            <dd>{{ $video->failureReason }}</dd>
                        @endif
                        <dt>{{ __('videocore::videos.header.duration') }}</dt>
                        <dd>{{ $video->durationSeconds !== null ? \Core45\VideoCore\Library\VideoDuration::format($video->durationSeconds) : __('videocore::videos.header.unknown_value') }}</dd>
                        <dt>{{ __('videocore::videos.header.size') }}</dt>
                        <dd>{{ $video->sourceBytes !== null ? \Core45\VideoCore\Support\ByteFormatter::format($video->sourceBytes) : __('videocore::videos.header.unknown_value') }}</dd>
                        <dt>{{ __('videocore::videos.header.dimensions') }}</dt>
                        <dd>{{ $video->width && $video->height ? $video->width.' × '.$video->height : __('videocore::videos.header.unknown_value') }}</dd>
                        @if($video->createdAt)
                            <dt>{{ __('videocore::videos.header.created') }}</dt>
                            <dd>{{ $video->createdAt->timezone((string) config('app.timezone'))->format('d.m.Y H:i') }}</dd>
                        @endif
                        <dt>{{ __('videocore::videos.header.updated') }}</dt>
                        <dd>{{ $video->updatedAt->timezone((string) config('app.timezone'))->format('d.m.Y H:i') }}</dd>
                        <dt>{{ __('videocore::videos.protection.heading') }}</dt>
                        <dd>{{ __($video->requireSignedEmbed ? 'videocore::library.protection.protected' : 'videocore::library.protection.public') }}</dd>
                    </dl>
                </div>
                @if($video->description)
                    <p style="margin-top: 1rem; white-space: pre-line;">{{ $video->description }}</p>
                @endif
            </x-filament::section>

            @if($video->isEditable())
                <x-filament::section :heading="__('videocore::videos.embed.heading')">
                    @php($embedCode = $this->embedCode())
                    @if($embedCode)
                        <p><strong>{{ __('videocore::videos.embed.url') }}</strong></p>
                        <x-filament::input.wrapper>
                            <x-filament::input type="text" readonly :value="$embedCode->url" />
                        </x-filament::input.wrapper>
                        <p style="margin-top: 0.75rem;"><strong>{{ __('videocore::videos.embed.code') }}</strong></p>
                        <x-filament::input.wrapper>
                            <textarea readonly rows="3" class="fi-input" style="width: 100%; font-family: monospace;">{{ $embedCode->html }}</textarea>
                        </x-filament::input.wrapper>
                        @if($video->requireSignedEmbed)
                            <p style="margin-top: 0.5rem; opacity: 0.7;">{{ __('videocore::videos.embed.signed_note') }}</p>
                        @endif
                    @else
                        <p>{{ __('videocore::videos.embed.unavailable') }}</p>
                    @endif
                </x-filament::section>
            @endif

            <x-filament::section :heading="__('videocore::videos.rules.heading')" :description="__('videocore::videos.rules.intro')">
                @if($this->shopNotAllowed())
                    <p style="color: var(--warning-600);">{{ __('videocore::videos.rules.shop_not_allowed') }}</p>
                @endif
                @if($video->rules === [])
                    <p>{{ __('videocore::videos.rules.empty') }}</p>
                @else
                    <table style="width: 100%; text-align: start;">
                        <thead>
                            <tr>
                                <th style="text-align: start;">{{ __('videocore::videos.rules.origin') }}</th>
                                <th style="text-align: start;">{{ __('videocore::videos.rules.path_mode') }}</th>
                                <th style="text-align: start;">{{ __('videocore::videos.rules.path_rule') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($video->rules as $rule)
                                <tr wire:key="videocore-rule-{{ $rule->id }}">
                                    <td>{{ $rule->origin }}</td>
                                    <td>{{ __('videocore::videos.rules.mode.'.$rule->pathMode->value) }}</td>
                                    <td>{{ $rule->pathRule ?? '–' }}</td>
                                    <td style="text-align: end;">{{ ($this->removeRuleAction)(['rule' => $rule->id]) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
                <div style="display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: 1rem;">
                    {{ $this->addRuleAction }}
                    {{ $this->allowShopOriginsAction }}
                </div>
            </x-filament::section>

            <x-filament::section :heading="__('videocore::library.used_in.title')">
                @php($references = $this->references())
                @if($references === [])
                    <p>{{ __('videocore::library.used_in.empty') }}</p>
                @else
                    <ul style="list-style: disc; padding-inline-start: 1.25rem;">
                        @foreach($references as $reference)
                            <li>
                                @if($reference->url)
                                    <x-filament::link :href="$reference->url">{{ $reference->label }}</x-filament::link>
                                @else
                                    {{ $reference->label }}
                                @endif
                                <span style="opacity: 0.7;">({{ $reference->isPublic ? __('videocore::library.used_in.public') : __('videocore::library.used_in.lesson') }})</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>
        </div>
    @endif
</x-filament-panels::page>
