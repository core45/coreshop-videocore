<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Fixture of the shared CoreShop `webinars` model (Astrotomic translatable).
 */
class Webinar extends Model implements TranslatableContract
{
    use Translatable;

    protected $table = 'webinars';

    protected $guarded = [];

    /** @var list<string> */
    public $translatedAttributes = ['name', 'iframe'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
