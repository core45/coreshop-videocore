{{--
    A chart; the page prints the table of the same numbers beneath it, so it is complete without JavaScript.
    Variables: $chartId, $type (line|bar), $labels (list<string>), $datasets (list<array{label: string, data: list<int|float|null>}>), $percentAxis (bool, optional).
--}}
<div class="videocore-chart mb-3" style="position: relative; height: 260px;">
    <canvas id="{{ $chartId }}" role="img" aria-label="{{ $chartLabel ?? '' }}"></canvas>
</div>
<script type="application/json" data-videocore-chart="{{ $chartId }}">{!! json_encode(['type' => $type, 'labels' => array_values($labels), 'datasets' => array_values($datasets), 'percent' => (bool) ($percentAxis ?? false)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
