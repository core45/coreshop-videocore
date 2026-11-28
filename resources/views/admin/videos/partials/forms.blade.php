{{-- Details, player options, allowed websites, protection. Variables from show.blade.php: $video, $canManage, $shopOrigins, $shopNotAllowed, $protectionAvailable. --}}
@php
    $embed = $video->embed;
    $sizing = old('sizing', $embed?->sizing->value ?? 'responsive');
@endphp

<div class="card" id="details">
    <div class="card-header">{{ __('videocore::videos.details.heading') }}</div>
    <div class="card-body">
        <form method="POST" action="{{ route('admin.videocore.videos.details', ['video' => $video->id]) }}">
            @csrf
            @method('PATCH')
            <fieldset @disabled(! $canManage)>
            <div class="form-group">
                <label for="vc-title">{{ __('videocore::videos.details.title') }}</label>
                <input type="text" id="vc-title" name="title" maxlength="255" required class="form-control {{ $errors->details->has('title') ? 'is-invalid' : '' }}" value="{{ old('title', $video->title) }}">
                @foreach($errors->details->get('title') as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
            </div>
            <div class="form-group">
                <label for="vc-description">{{ __('videocore::videos.details.description') }}</label>
                <textarea id="vc-description" name="description" rows="4" maxlength="5000" class="form-control {{ $errors->details->has('description') ? 'is-invalid' : '' }}">{{ old('description', $video->description) }}</textarea>
                @foreach($errors->details->get('description') as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
            </div>
            @foreach($errors->details->get('general') as $message)<div class="text-danger mb-2">{{ $message }}</div>@endforeach
            <button type="submit" class="btn btn-primary">{{ __('videocore::videos.details.save') }}</button>
            </fieldset>
        </form>
    </div>
</div>

<div class="card" id="player">
    <div class="card-header">{{ __('videocore::videos.player.heading') }}</div>
    <div class="card-body">
        <form method="POST" action="{{ route('admin.videocore.videos.player', ['video' => $video->id]) }}">
            @csrf
            @method('PATCH')
            <fieldset @disabled(! $canManage)>
            <div class="form-group">
                <label for="vc-sizing">{{ __('videocore::videos.player.sizing') }}</label>
                <select id="vc-sizing" name="sizing" class="form-control {{ $errors->player->has('sizing') ? 'is-invalid' : '' }}">
                    <option value="responsive" @selected($sizing === 'responsive')>{{ __('videocore::videos.player.responsive') }}</option>
                    <option value="fixed" @selected($sizing === 'fixed')>{{ __('videocore::videos.player.fixed') }}</option>
                </select>
                @foreach($errors->player->get('sizing') as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
            </div>
            <div class="form-row">
                <div class="form-group col-md-3">
                    <label for="vc-width">{{ __('videocore::videos.player.width') }}</label>
                    <input type="number" id="vc-width" name="width" min="160" max="7680" required class="form-control {{ $errors->player->has('width') ? 'is-invalid' : '' }}" value="{{ old('width', $embed?->width) }}">
                    @foreach($errors->player->get('width') as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
                </div>
                <div class="form-group col-md-3">
                    <label for="vc-height">{{ __('videocore::videos.player.height') }}</label>
                    <input type="number" id="vc-height" name="height" min="90" max="4320" required class="form-control {{ $errors->player->has('height') ? 'is-invalid' : '' }}" value="{{ old('height', $embed?->height) }}">
                    @foreach($errors->player->get('height') as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
                </div>
            </div>
            <p class="help-block text-muted">{{ __('videocore::videos.player.size_hint') }}</p>
            @foreach(['autoplay' => $embed?->autoplay, 'mute' => $embed?->mute, 'loop' => $embed?->loop] as $option => $current)
                <div class="form-check mb-1">
                    <input type="checkbox" class="form-check-input" id="vc-{{ $option }}" name="{{ $option }}" value="1" @checked(old($option, $current))>
                    <label class="form-check-label" for="vc-{{ $option }}">{{ __('videocore::videos.player.'.$option) }}</label>
                </div>
            @endforeach
            @foreach($errors->player->get('general') as $message)<div class="text-danger mt-2">{{ $message }}</div>@endforeach
            <button type="submit" class="btn btn-primary mt-3">{{ __('videocore::videos.player.save') }}</button>
            </fieldset>
        </form>
    </div>
</div>

<div class="card" id="rules">
    <div class="card-header">{{ __('videocore::videos.rules.heading') }}</div>
    <div class="card-body">
        <p>{{ __('videocore::videos.rules.intro') }}</p>
        @if($shopNotAllowed)
            <div class="alert alert-warning" role="alert">{{ __('videocore::videos.rules.shop_not_allowed') }}</div>
        @endif
        @if($video->rules === [])
            <p class="text-muted">{{ __('videocore::videos.rules.empty') }}</p>
        @else
            <table class="table table-bordered table-striped">
                <thead>
                    <tr>
                        <th>{{ __('videocore::videos.rules.origin') }}</th>
                        <th>{{ __('videocore::videos.rules.path_mode') }}</th>
                        <th>{{ __('videocore::videos.rules.path_rule') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($video->rules as $rule)
                        <tr>
                            <td>{{ $rule->origin }}</td>
                            <td>{{ __('videocore::videos.rules.mode.'.$rule->pathMode->value) }}</td>
                            <td>{{ $rule->pathRule ?? '-' }}</td>
                            <td class="text-right">
                                @if($canManage)
                                    <form method="POST" action="{{ route('admin.videocore.videos.rules.destroy', ['video' => $video->id, 'rule' => $rule->id]) }}" onsubmit="return confirm(@js(__('videocore::videos.rules.remove_confirm', ['origin' => $rule->origin])));" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('videocore::videos.rules.remove') }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="small text-muted">{{ __('videocore::videos.rules.path_note') }}</p>
        @endif

        @if($canManage)
            <hr>
            <h5>{{ __('videocore::videos.rules.add_heading') }}</h5>
            <form method="POST" action="{{ route('admin.videocore.videos.rules.store', ['video' => $video->id]) }}" id="videocore-rule-form">
                @csrf
                <div class="form-row">
                    <div class="form-group col-md-5">
                        <label for="vc-origin">{{ __('videocore::videos.rules.origin') }}</label>
                        <input type="text" id="vc-origin" name="origin" required maxlength="255" pattern="https://[^\s/]+/?" inputmode="url" placeholder="{{ __('videocore::videos.rules.origin_placeholder') }}" class="form-control {{ $errors->rules->has('origin') ? 'is-invalid' : '' }}" value="{{ old('origin') }}">
                        @foreach($errors->rules->get('origin') as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
                        <small class="form-text text-muted">{{ __('videocore::videos.rules.origin_hint') }}</small>
                    </div>
                    <div class="form-group col-md-3">
                        <label for="vc-path-mode">{{ __('videocore::videos.rules.path_mode') }}</label>
                        <select id="vc-path-mode" name="path_mode" class="form-control">
                            @foreach(['off', 'exact', 'prefix'] as $mode)
                                <option value="{{ $mode }}" @selected(old('path_mode', 'off') === $mode)>{{ __('videocore::videos.rules.mode.'.$mode) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-4">
                        <label for="vc-path-rule">{{ __('videocore::videos.rules.path_rule') }}</label>
                        <input type="text" id="vc-path-rule" name="path_rule" maxlength="255" placeholder="/" class="form-control {{ $errors->rules->has('path_rule') ? 'is-invalid' : '' }}" value="{{ old('path_rule') }}">
                        @foreach($errors->rules->get('path_rule') as $message)<div class="invalid-feedback d-block">{{ $message }}</div>@endforeach
                        <small class="form-text text-muted">{{ __('videocore::videos.rules.path_hint') }}</small>
                    </div>
                </div>
                @foreach($errors->rules->get('general') as $message)<div class="text-danger mb-2">{{ $message }}</div>@endforeach
                <p class="small text-muted">{{ __('videocore::videos.rules.replace_hint') }}</p>
                <button type="submit" class="btn btn-primary">{{ __('videocore::videos.rules.add') }}</button>
            </form>

            <hr>
            <form method="POST" action="{{ route('admin.videocore.videos.rules.shop-origins', ['video' => $video->id]) }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary" @disabled($shopOrigins === [])>{{ __('videocore::videos.rules.add_shop') }}</button>
                <small class="form-text text-muted">{{ $shopOrigins === [] ? __('videocore::videos.rules.no_shop_origins') : __('videocore::videos.rules.add_shop_hint') }}</small>
            </form>
        @endif
    </div>
</div>

@if($protectionAvailable)
    <div class="card" id="protection">
        <div class="card-header">{{ __('videocore::videos.protection.heading') }}
            <span class="badge {{ $video->requireSignedEmbed ? 'badge-success' : 'badge-secondary' }}">{{ $video->requireSignedEmbed ? __('videocore::videos.protection.on') : __('videocore::videos.protection.off') }}</span>
        </div>
        <div class="card-body">
            <p>{{ __('videocore::videos.protection.intro') }}</p>
            <p class="text-muted">{{ __('videocore::videos.protection.explain') }}</p>
            @if($canManage)
                <form method="POST" action="{{ route('admin.videocore.videos.protection', ['video' => $video->id]) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="require_signed_embed" value="0">
                    <div class="form-check mb-3">
                        <input type="checkbox" class="form-check-input" id="vc-require-signed" name="require_signed_embed" value="1" @checked($video->requireSignedEmbed)>
                        <label class="form-check-label" for="vc-require-signed">{{ __('videocore::videos.protection.switch') }}</label>
                    </div>
                    <button type="submit" class="btn btn-primary">{{ __('videocore::videos.protection.save') }}</button>
                </form>
            @endif
        </div>
    </div>
@endif
