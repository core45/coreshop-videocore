<?php

declare(strict_types=1);

use Core45\VideoCore\Tests\Profiles;
use Core45\VideoCore\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(Profiles\FilamentPanelProfile::class)->use(RefreshDatabase::class)->in('Profiles/FilamentPanel');
pest()->extend(Profiles\FilamentProfile::class)->use(RefreshDatabase::class)->in('Profiles/Filament');
pest()->extend(Profiles\NoAdminProfile::class)->use(RefreshDatabase::class)->in('Profiles/NoAdmin');
pest()->extend(Profiles\BareProfile::class)->use(RefreshDatabase::class)->in('Profiles/Bare');
pest()->extend(Profiles\CoreShop9Profile::class)->use(RefreshDatabase::class)->in('Profiles/CoreShop9');
pest()->extend(Profiles\SpatieProfile::class)->use(RefreshDatabase::class)->in('Profiles/Spatie');
