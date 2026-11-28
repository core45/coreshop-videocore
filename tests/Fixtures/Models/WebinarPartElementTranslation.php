<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Fixture translation row of `webinar_part_element_translations`.
 */
class WebinarPartElementTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'webinar_part_element_translations';

    protected $guarded = [];
}
