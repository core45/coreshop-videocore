<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Profiles;

use Core45\VideoCore\Tests\TestCase;

/**
 * A shop that serves no package admin (`videocore.admin.driver` = none).
 */
abstract class NoAdminProfile extends TestCase
{
    protected function defineProfile($app): void
    {
        $app['config']->set('videocore.admin.driver', 'none');
    }
}
