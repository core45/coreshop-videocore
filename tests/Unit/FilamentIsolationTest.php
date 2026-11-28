<?php

declare(strict_types=1);

/*
 * The package boots in shops without Filament: only the plugin's own namespace may use Filament classes. The
 * directories the service provider discovers classes in (Console, Doctor/Checks, Schedule, Listeners) are
 * outside it, so discovery never loads a Filament class.
 */
arch('only the Filament plugin uses Filament')
    ->expect('Core45\VideoCore')
    ->not->toUse('Filament')
    ->ignoring('Core45\VideoCore\Filament');

arch('the plugin namespace is not used by the rest of the package')
    ->expect('Core45\VideoCore\Filament')
    ->toOnlyBeUsedIn('Core45\VideoCore\Filament');
