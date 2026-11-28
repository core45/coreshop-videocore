{{--
    The upload page (Core45\VideoCore\Filament\Pages\UploadPage). The container is wire:ignore: the script owns
    it, and the widget URL (with its one-time code) is set as the iframe src from the script only.
--}}
<x-filament-panels::page>
    @if(! $this->isConfigured())
        <x-filament::section>
            <p>{{ __('videocore::uploads.button_not_configured') }}</p>
            <p>{{ __('videocore::uploads.not_configured_hint') }}</p>
        </x-filament::section>
    @else
        <x-filament::section>
            <div wire:ignore data-videocore-filament-upload data-config="{{ json_encode($this->widgetConfig(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) }}">
                <div data-role="status" role="status" aria-live="polite" hidden style="margin-bottom: 1rem;"></div>

                <div data-step="intro" style="display: grid; gap: 0.75rem; max-width: 36rem;">
                    <label for="videocore-upload-title">{{ __('videocore::uploads.title_label') }}</label>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" id="videocore-upload-title" maxlength="255" data-role="title" autocomplete="off" />
                    </x-filament::input.wrapper>
                    <p style="opacity: 0.7; font-size: 0.875rem;">{{ __('videocore::uploads.title_help') }}</p>
                    <div><x-filament::button type="button" data-action="start">{{ __('videocore::uploads.start') }}</x-filament::button></div>
                </div>

                <div data-step="resume" hidden style="display: grid; gap: 0.75rem;">
                    <p><strong>{{ __('videocore::uploads.resume_heading') }}</strong></p>
                    <p>{{ __('videocore::uploads.resume_help') }}</p>
                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                        <x-filament::button type="button" data-action="resume">{{ __('videocore::uploads.resume') }}</x-filament::button>
                        <x-filament::button type="button" color="gray" data-action="start-new">{{ __('videocore::uploads.start_new') }}</x-filament::button>
                    </div>
                </div>

                <div data-step="retry" hidden>
                    <x-filament::button type="button" color="gray" data-action="retry">{{ __('videocore::uploads.try_again') }}</x-filament::button>
                </div>

                <div data-role="frame" style="margin-top: 1rem;"></div>
            </div>
        </x-filament::section>

        @script
        <script>{!! \Core45\VideoCore\Filament\Support\UploadPageConfig::script() !!}</script>
        @endscript
    @endif
</x-filament-panels::page>
