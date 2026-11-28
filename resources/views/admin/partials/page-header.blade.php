{{-- Page header of the VideoCore admin pages. Variables: $title (string, HTML already escaped by Blade's @section), $actions (optional, trusted HTML of buttons). --}}
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">{!! $title !!}</h1>
    @if(! empty($actions))
        <div>{!! $actions !!}</div>
    @endif
</div>
