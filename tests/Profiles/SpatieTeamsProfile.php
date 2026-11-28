<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Profiles;

/**
 * A spatie/laravel-permission shop with teams switched on (`permission.teams`), so the role table has a
 * team column and a role name can exist once globally and once per team.
 */
abstract class SpatieTeamsProfile extends SpatieProfile
{
    protected function defineProfile($app): void
    {
        parent::defineProfile($app);

        $app['config']->set('permission.teams', true);
    }
}
