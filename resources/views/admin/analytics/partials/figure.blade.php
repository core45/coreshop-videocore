{{-- One figure. Variables: $value (null = not available), $type (int|percent|duration|bytes|decimal), $reason (translation key under videocore::analytics.missing). --}}
@if($value === null)<abbr title="{{ __('videocore::analytics.missing.'.($reason ?? 'not_available')) }}">&mdash;</abbr>@else{{ match ($type) {
    'percent' => \Core45\VideoCore\Analytics\Format::percent((float) $value),
    'duration' => \Core45\VideoCore\Analytics\Format::duration((int) $value),
    'bytes' => \Core45\VideoCore\Analytics\Format::bytes((int) $value),
    'decimal' => \Core45\VideoCore\Analytics\Format::decimal((float) $value),
    default => \Core45\VideoCore\Analytics\Format::integer((int) $value),
} }}@endif
