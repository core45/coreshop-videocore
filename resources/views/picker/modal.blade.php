{{-- The one modal shared by every picker on the page. Its inputs have no name, so they never post with the form. --}}
<div class="modal fade" id="videocore-picker-modal" tabindex="-1" role="dialog" aria-labelledby="videocore-picker-title" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="videocore-picker-title">{{ __('videocore::picker.modal_title') }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('videocore::picker.close') }}"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <ul class="nav nav-tabs mb-3">
                    <li class="nav-item"><a class="nav-link active" href="#" data-tab="library">{{ __('videocore::picker.tab_library') }}</a></li>
                    <li class="nav-item"><a class="nav-link" href="#" data-tab="url">{{ __('videocore::picker.tab_url') }}</a></li>
                </ul>
                <div data-pane="library">
                    <div class="form-row mb-2">
                        <div class="col-8"><input type="search" class="form-control" data-role="q" placeholder="{{ __('videocore::picker.search') }}" autocomplete="off"></div>
                        <div class="col-4">
                            <select class="form-control" data-role="state">
                                <option value="">{{ __('videocore::picker.all_states') }}</option>
                                @foreach(\Core45\VideoCore\Enums\VideoState::cases() as $pickerState)
                                    @if(! in_array($pickerState, [\Core45\VideoCore\Enums\VideoState::Unknown, \Core45\VideoCore\Enums\VideoState::Deleted], true))
                                        <option value="{{ $pickerState->value }}">{{ __('videocore::common.video_states.'.$pickerState->value) }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div data-role="status" class="text-muted small mb-2" aria-live="polite"></div>
                    <table class="table table-sm table-hover mb-2"><tbody data-role="rows"></tbody></table>
                    <div class="d-flex justify-content-between align-items-center">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-role="prev">{{ __('videocore::picker.previous') }}</button>
                        <span class="small text-muted" data-role="pageinfo"></span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-role="next">{{ __('videocore::picker.next') }}</button>
                    </div>
                </div>
                <div data-pane="url" class="d-none">
                    <div class="form-group">
                        <label for="videocore-picker-url">{{ __('videocore::picker.url_label') }}</label>
                        <input type="text" id="videocore-picker-url" class="form-control" data-role="url" autocomplete="off">
                    </div>
                    <button type="button" class="btn btn-primary" data-role="use-url">{{ __('videocore::picker.use_url') }}</button>
                </div>
            </div>
        </div>
    </div>
</div>
