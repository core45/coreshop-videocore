<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\ContentEditUrl;
use Core45\VideoCore\Host\FilamentContentEditUrl;
use Core45\VideoCore\Library\ContentType;
use Core45\VideoCore\Tests\Fixtures\Filament\Resources\PostResource;
use Core45\VideoCore\Tests\Fixtures\Models\Post;
use Core45\VideoCore\Tests\Fixtures\Shop;

it('binds the Filament edit links for the filament admin driver', function (): void {
    expect(resolve(ContentEditUrl::class))->toBeInstanceOf(FilamentContentEditUrl::class);
});

it('links a webinar to its edit page, a part to its webinar\'s parts page and an element to its part\'s elements page', function (): void {
    $webinar = Shop::webinar();
    $part = Shop::part($webinar);
    $element = Shop::element($part);
    $urls = resolve(ContentEditUrl::class);

    expect($urls->for(ContentType::Webinar, $webinar->id))->toBe(url("admin/webinars/{$webinar->id}/edit"))
        ->and($urls->for(ContentType::WebinarPart, $part->id))->toBe(url("admin/webinars/{$webinar->id}/parts"))
        ->and($urls->for(ContentType::WebinarPartElement, $element->id))->toBe(url("admin/webinars/{$webinar->id}/parts/{$part->id}/elements"));
});

it('links a post to its edit page', function (): void {
    $post = Post::query()->create([]);

    expect(resolve(ContentEditUrl::class)->for(ContentType::Post, $post->id))->toBe(url("admin/posts/{$post->id}/edit"));
});

it('yields no link for a missing resource class, a missing parent row or the promo source', function (): void {
    $urls = resolve(ContentEditUrl::class);

    expect($urls->for(ContentType::Product, 1))->toBeNull()
        ->and($urls->for(ContentType::WebinarPart, 999))->toBeNull()
        ->and($urls->for(ContentType::WebinarPartElement, 999))->toBeNull()
        ->and($urls->for(ContentType::Promo, 1))->toBeNull();
});

it('yields no link when the configured resource has no such page', function (): void {
    config(['videocore.admin.filament.resources.webinar' => PostResource::class]);
    $part = Shop::part(Shop::webinar());

    expect(resolve(ContentEditUrl::class)->for(ContentType::WebinarPart, $part->id))->toBeNull();
});
