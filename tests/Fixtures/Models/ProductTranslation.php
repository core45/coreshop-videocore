<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Fixture translation row of `product_translations`.
 */
class ProductTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'product_translations';

    protected $guarded = [];
}
