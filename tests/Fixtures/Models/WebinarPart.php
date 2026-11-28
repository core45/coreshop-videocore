<?php

declare(strict_types=1);

namespace Core45\VideoCore\Tests\Fixtures\Models;

use Astrotomic\Translatable\Contracts\Translatable as TranslatableContract;
use Astrotomic\Translatable\Translatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fixture of the shared CoreShop `webinar_parts` model (Astrotomic translatable).
 */
class WebinarPart extends Model implements TranslatableContract
{
    use Translatable;

    protected $table = 'webinar_parts';

    protected $guarded = [];

    /** @var list<string> */
    public $translatedAttributes = ['name', 'iframe'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Webinar, $this>
     */
    public function webinar(): BelongsTo
    {
        return $this->belongsTo(Webinar::class);
    }
}
