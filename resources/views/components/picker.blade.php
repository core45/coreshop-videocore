{{--
    Video field with a "Choose from library" button:

        <x-videocore::picker name="iframe[pl]" :value="$current" context="lesson" :id="..." :label="..." :required="true" :multiline="true" />

    It posts the same field name as a plain input or textarea, so the form still works with JavaScript off.
    One modal and one script are rendered per page, however many pickers it holds. See docs/attachment.md.
--}}
@props(['name', 'value' => null, 'context' => 'public', 'id' => null, 'label' => null, 'required' => false, 'multiline' => false, 'rows' => 3])
@php
    $pickerValue = is_string($value) ? $value : '';
    $pickerId = $id ?? 'videocore-picker-'.substr(md5((string) $name), 0, 10);
    $pickerContext = $context === 'lesson' ? 'lesson' : 'public';
    $pickerBase = config('videocore.url');
    $pickerParsed = is_string($pickerBase) && $pickerValue !== '' ? \Core45\VideoCore\Embed\VideoCoreUrl::tryParse($pickerValue, $pickerBase) : null;
    $pickerRow = $pickerParsed === null ? null : resolve(\Core45\VideoCore\Picker\PickerSearch::class)->find(\Core45\VideoCore\Attachment\AttachmentContext::fromName($pickerContext), $pickerParsed->videoId());
    $pickerErrorKey = trim(str_replace(['[', ']'], ['.', ''], (string) $name), '.');
    $pickerHasError = isset($errors) && $errors->has($pickerErrorKey);
    $pickerErrorId = $pickerId.'-error';
    $pickerAvailable = \Illuminate\Support\Facades\Route::has('admin.videocore.picker.search') && \Illuminate\Support\Facades\Gate::allows((string) config('videocore.permissions.access'));
@endphp
<div class="videocore-picker" data-videocore-picker data-context="{{ $pickerContext }}" data-field="#{{ $pickerId }}">
    @if($label)
        <label for="{{ $pickerId }}">{{ $label }}@if($required) *@endif</label>
    @endif
    @if($multiline)
        <textarea id="{{ $pickerId }}" name="{{ $name }}" rows="{{ $rows }}" class="form-control @if($pickerHasError) is-invalid @endif" @if($pickerHasError) aria-invalid="true" aria-describedby="{{ $pickerErrorId }}" @endif @required($required)>{{ $pickerValue }}</textarea>
    @else
        <input type="text" id="{{ $pickerId }}" name="{{ $name }}" value="{{ $pickerValue }}" class="form-control @if($pickerHasError) is-invalid @endif" @if($pickerHasError) aria-invalid="true" aria-describedby="{{ $pickerErrorId }}" @endif @required($required)>
    @endif
    @if($pickerHasError)
        <div id="{{ $pickerErrorId }}" class="invalid-feedback d-block">{{ $errors->first($pickerErrorKey) }}</div>
    @endif
    @if($pickerAvailable)
        <div class="mt-1">
            <button type="button" class="btn btn-sm btn-outline-primary d-none" data-role="choose">
                <i class="fa fa-film"></i> {{ __('videocore::picker.choose') }}
            </button>
        </div>
    @endif
    <div class="videocore-picker-summary small mt-1" data-role="summary">
        @if($pickerParsed !== null)
            @if($pickerRow === null)
                <div class="alert alert-warning py-1 mb-0">{{ __('videocore::picker.unknown_video') }}</div>
            @elseif($pickerRow['state'] === 'deleted')
                <div class="alert alert-warning py-1 mb-0">{{ __('videocore::picker.deleted_video') }}</div>
            @else
                <span>
                    <strong>{{ $pickerRow['title'] }}</strong>
                    <span class="badge {{ \Core45\VideoCore\Enums\VideoState::from($pickerRow['state'])->badgeClass() }}">{{ $pickerRow['state_label'] }}</span>
                    @if($pickerRow['detail_url'])
                        <a href="{{ $pickerRow['detail_url'] }}" target="_blank" rel="noopener">{{ __('videocore::picker.open_video') }}</a>
                    @endif
                </span>
            @endif
        @endif
    </div>
</div>
@if($pickerAvailable)
    @once
        @include('videocore::picker.modal')
        @include('videocore::picker.script')
    @endonce
@endif
