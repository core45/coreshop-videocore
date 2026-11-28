{{-- Package flash messages, in the markup of the host layout's alerts. --}}
@foreach(['videocore_status' => 'alert-success', 'videocore_notice' => 'alert-info', 'videocore_error' => 'alert-danger'] as $flashKey => $flashClass)
    @if(session($flashKey))
        <div class="row mb-2">
            <div class="col-lg-12">
                <div class="alert {{ $flashClass }}" role="alert">{{ session($flashKey) }}</div>
            </div>
        </div>
    @endif
@endforeach
