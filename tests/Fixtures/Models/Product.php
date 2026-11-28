<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Fixture of the shared CoreShop `products` model (Astrotomic translatable).
 */
class Product extends Model implements TranslatableContract
{
    use Translatable;

    protected $table = 'products';

    protected $guarded = [];

    /** @var list<string> */
    public $translatedAttributes = ['name', 'video'];
}
