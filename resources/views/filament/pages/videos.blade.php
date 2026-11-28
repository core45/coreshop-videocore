{{--
    The library page (Core45\VideoCore\Filament\Pages\VideosPage): connection notices, quota cards, broken
    references, then the table on the account's mirror.
--}}
<x-filament-panels::page>
    @php($connection = $this->connection())
    @if($connection->state === \Core45\VideoCore\Support\ConnectionState::NotConfigured)
        <x-filament::section>
            <p>{{ __('videocore::library.not_configured') }}</p>
            @if(\Core45\VideoCore\Filament\Pages\ConnectionPage::canAccess())
                <x-filament::link :href="\Core45\VideoCore\Filament\Pages\ConnectionPage::getUrl()">{{ __('videocore::library.open_connection') }}</x-filament::link>
            @endif
        </x-filament::section>
    @elseif(! $connection->state->hasAccount())
        <x-filament::section>
            <p>{{ __('videocore::connection.live.messages.'.$connection->state->value) }} {{ __('videocore::library.showing_mirror') }}</p>
        </x-filament::section>
    @endif

    @if($connection->account)
        @include('videocore::filament.partials.quota-cards', ['account' => $connection->account])
    @endif

    @php($broken = $this->brokenReferences())
    @if($broken !== [])
        <x-filament::section :heading="__('videocore::library.broken.title')" :description="__('videocore::library.broken.intro')">
            <ul style="list-style: disc; padding-inline-start: 1.25rem;">
                @foreach($broken as $reference)
                    <li>
                        @foreach($reference->references as $item)
                            @if($item->editUrl)
                                <x-filament::link :href="$item->editUrl">{{ $item->title }}</x-filament::link>@if(! $loop->last), @endif
                            @else
                                {{ $item->title }}@if(! $loop->last), @endif
                            @endif
                        @endforeach
                        &mdash;
                        {{ $reference->isMissing()
                            ? __('videocore::library.broken.missing')
                            : __('videocore::library.broken.state', ['state' => __('videocore::common.video_states.'.$reference->status)]) }}
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
