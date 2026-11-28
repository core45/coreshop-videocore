<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Fixture translation row of `webinar_translations`.
 */
class WebinarTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'webinar_translations';

    protected $guarded = [];
}
