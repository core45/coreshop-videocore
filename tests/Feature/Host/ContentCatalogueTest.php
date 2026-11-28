<?php

declare(strict_types=1);

use Core45\VideoCore\Doctor\Checks\ShieldPermissionsCheck;
use Core45\VideoCore\Doctor\CheckStatus;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Host\ContentCatalogue;
use Core45\VideoCore\Library\ContentType;
use Core45\VideoCore\Library\UsedInScanner;
use Core45\VideoCore\Listeners\ForgetUsedInOnContentChange;
use Core45\VideoCore\Support\InstalledPackages;
use Core45\VideoCore\Tests\Fixtures\FakeInstalledPackages;
use Core45\VideoCore\Tests\Fixtures\Models\Post;
use Core45\VideoCore\Tests\Fixtures\Models\Product;
use Core45\VideoCore\Tests\Fixtures\Models\Webinar;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPart;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPartElement;
use Core45\VideoCore\Tests\Fixtures\Shop;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    config(['videocore.url' => Shop::VIDEOCORE_URL, 'videocore.library.used_in_cache_seconds' => 0]);
});

it('describes the shared CoreShop schema by default', function (): void {
    $element = ContentCatalogue::require(ContentType::WebinarPartElement);

    expect(ContentType::stored())->toBe([ContentType::Webinar, ContentType::WebinarPart, ContentType::WebinarPartElement, ContentType::Post, ContentType::Product])
        ->and($element->translationTable)->toBe('webinar_part_element_translations')
        ->and($element->foreignKey)->toBe('webinar_part_element_id')
        ->and($element->urlColumn)->toBe('iframe')
        ->and($element->parent)->toBe('webinar_part')
        ->and($element->parentKey)->toBe('webinar_part_id')
        ->and($element->isLesson)->toBeTrue()
        ->and(ContentType::Post->titleColumn())->toBe('title')
        ->and(ContentType::Product->isLessonContext())->toBeFalse()
        ->and(ContentType::Promo->isLessonContext())->toBeFalse()
        ->and(ContentType::Webinar->modelClass())->toBe(Webinar::class)
        ->and(ForgetUsedInOnContentChange::models())->toBe([Webinar::class, WebinarPart::class, WebinarPartElement::class, Post::class, Product::class]);
});

it('ignores a model class that does not exist in the shop', function (): void {
    config(['videocore.content.post.model' => 'App\\Models\\Post']);

    expect(ContentType::Post->modelClass())->toBeNull()
        ->and(ForgetUsedInOnContentChange::models())->not->toContain('App\\Models\\Post');
});

it('switches a type off when its entry is null', function (): void {
    $post = Post::query()->create();
    $post->translateOrNew('pl')->fill(['title' => 'News', 'video' => Shop::videoUrl()]);
    $post->save();

    expect(resolve(UsedInScanner::class)->referencesFor(Shop::VIDEO_ID))->toHaveCount(1);

    config(['videocore.content.post' => null]);

    expect(ContentType::stored())->not->toContain(ContentType::Post)
        ->and(resolve(UsedInScanner::class)->referencesFor(Shop::VIDEO_ID))->toBe([]);
});

it('reads a type from the configured table and columns', function (): void {
    Schema::create('lesson_texts', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('lesson_id');
        $table->string('lang');
        $table->string('heading');
        $table->text('embed')->nullable();
    });
    DB::table('lesson_texts')->insert(['lesson_id' => 5, 'lang' => 'en', 'heading' => 'Breathing', 'embed' => Shop::videoUrl()]);
    config(['videocore.content.webinar' => [
        'model' => null,
        'translation_table' => 'lesson_texts',
        'foreign_key' => 'lesson_id',
        'locale_column' => 'lang',
        'url_column' => 'embed',
        'title_column' => 'heading',
        'context' => 'lesson',
    ]]);

    $references = resolve(UsedInScanner::class)->referencesFor(Shop::VIDEO_ID);

    expect($references)->toHaveCount(1)
        ->and($references[0]->type)->toBe(ContentType::Webinar)
        ->and($references[0]->contentId)->toBe(5)
        ->and($references[0]->locale)->toBe('en')
        ->and($references[0]->title)->toBe('Breathing')
        ->and($references[0]->isLessonContext())->toBeTrue();
});

it('refuses a malformed catalogue entry', function (): void {
    config(['videocore.content.product.context' => 'members']);

    ContentCatalogue::require(ContentType::Product);
})->throws(InvalidArgumentException::class, 'context');

it('scans the config values listed in extra_sources, with their labels', function (): void {
    config([
        'shop.promo_video' => Shop::videoUrl(),
        'shop.trailer' => Shop::videoUrl(),
        'shop.empty' => '',
        'videocore.extra_sources' => ['shop.promo_video' => 'Free lesson', 'shop.trailer', 'shop.empty'],
    ]);

    $titles = array_map(fn ($reference) => $reference->title, resolve(UsedInScanner::class)->referencesFor(Shop::VIDEO_ID));

    expect($titles)->toBe(['Free lesson', __('videocore::library.used_in.types.promo')]);
});

it('no longer reads the old hard-coded promo key', function (): void {
    config(['coreshop.promo_free_lesson_video_url' => Shop::videoUrl()]);

    expect(resolve(UsedInScanner::class)->referencesFor(Shop::VIDEO_ID))->toBe([]);
});

describe('Filament Shield', function (): void {
    beforeEach(function (): void {
        $this->app->instance(InstalledPackages::class, new FakeInstalledPackages($this->app, shield: true));
    });

    it('fails until both permissions are listed in custom_permissions', function (array $listed, CheckStatus $status): void {
        config(['filament-shield.custom_permissions' => $listed, 'filament-shield.shield_resource.tabs.custom_permissions' => true]);

        expect(resolve(ShieldPermissionsCheck::class)->run(resolve(DoctorContext::class))->status)->toBe($status);
    })->with([
        'none' => [[], CheckStatus::Fail],
        'one' => [['videocore_access'], CheckStatus::Fail],
        'both as a list' => [['videocore_access', 'videocore_manage'], CheckStatus::Ok],
        'both as labels' => [['videocore_access' => 'Videos', 'videocore_manage' => 'Manage videos'], CheckStatus::Ok],
    ]);

    it('warns when the custom permissions tab is hidden', function (): void {
        config(['filament-shield.custom_permissions' => ['videocore_access', 'videocore_manage'], 'filament-shield.shield_resource.tabs.custom_permissions' => false]);

        expect(resolve(ShieldPermissionsCheck::class)->run(resolve(DoctorContext::class))->status)->toBe(CheckStatus::Warn);
    });
});
