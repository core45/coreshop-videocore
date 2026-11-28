{{-- Pages of a paged report. Variable: $report (has page, lastPage(), totalRows). --}}
@if($report->lastPage() > 1)
    <div style="display: flex; gap: 0.5rem; align-items: center; margin-top: 1rem;">
        <x-filament::button size="sm" color="gray" :disabled="$report->page <= 1" wire:click="$set('page', {{ max(1, $report->page - 1) }})">{{ __('videocore::analytics.pager.previous') }}</x-filament::button>
        <span>{{ __('videocore::analytics.pager.summary', ['page' => $report->page, 'pages' => $report->lastPage(), 'total' => \Core45\VideoCore\Analytics\Format::integer($report->totalRows)]) }}</span>
        <x-filament::button size="sm" color="gray" :disabled="$report->page >= $report->lastPage()" wire:click="$set('page', {{ min($report->lastPage(), $report->page + 1) }})">{{ __('videocore::analytics.pager.next') }}</x-filament::button>
    </div>
@endif
