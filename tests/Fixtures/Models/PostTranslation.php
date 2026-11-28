<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Fixture translation row of `post_translations`.
 */
class PostTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'post_translations';

    protected $guarded = [];
}
