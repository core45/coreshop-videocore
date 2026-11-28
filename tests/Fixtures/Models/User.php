<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Fixture shop user.
 */
class User extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];
}
