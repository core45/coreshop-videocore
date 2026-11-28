<?php

declare(strict_types=1);

use Core45\VideoCore\Tests\Feature\Player\PlayerFixtures;
use Core45\VideoCore\Tests\Feature\VideoCoreFixtures;
use Core45\VideoCore\Tests\Fixtures\Models\Webinar;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPart;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPartElement;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\View\ViewException;

beforeEach(function (): void {
    PlayerFixtures::configure();
    app()->setLocale('pl');
});

it('renders a public VideoCore URL as a plain canonical iframe and never signs, even with a secret', function (): void {
    $html = (string) $this->blade('<x-videocore::player context="public" :url="$url" title="Promo" />', [
        'url' => PlayerFixtures::videoUrl(suffix: '?autoplay=1&vc_exp=1900000300&vc_sig='.str_repeat('a', 64)),
    ]);

    expect($html)->toContain('src="'.PlayerFixtures::videoUrl().'?autoplay=1"')
        ->toContain('allow="autoplay; fullscreen; picture-in-picture"')
        ->toContain('referrerpolicy="no-referrer-when-downgrade"')
        ->toContain('allowfullscreen')
        ->toContain('title="Promo"')
        ->not->toContain('vc_')
        ->not->toContain('data-videocore-player');
});

it('renders a lesson video as a plain iframe without lazy loading when no secret is configured', function (): void {
    PlayerFixtures::configure(null);
    $webinar = Webinar::query()->findOrFail(PlayerFixtures::webinar(PlayerFixtures::videoUrl()));
    PlayerFixtures::viewAs($this, $webinar);

    $html = (string) $this->blade('<x-videocore::player context="lesson" :subject="$webinar" />', ['webinar' => $webinar]);

    expect($html)->toContain('src="'.PlayerFixtures::videoUrl().'"')
        ->toContain('referrerpolicy="no-referrer-when-downgrade"')
        ->not->toContain('loading="lazy"')
        ->not->toContain('vc_')
        ->not->toContain('data-videocore-player');
});

it('renders a lesson placeholder with only the subject type, id and locale when a secret is configured', function (string $type): void {
    $webinarId = PlayerFixtures::webinar(PlayerFixtures::videoUrl());
    $partId = PlayerFixtures::part($webinarId, PlayerFixtures::videoUrl());
    $elementId = PlayerFixtures::element($partId, PlayerFixtures::videoUrl());
    PlayerFixtures::viewAs($this, Webinar::query()->findOrFail($webinarId));
    [$subject, $id] = match ($type) {
        'webinar' => [Webinar::query()->findOrFail($webinarId), $webinarId],
        'part' => [WebinarPart::query()->findOrFail($partId), $partId],
        'element' => [WebinarPartElement::query()->findOrFail($elementId), $elementId],
    };

    $html = (string) $this->blade('<x-videocore::player context="lesson" :subject="$subject" title="Lekcja" />', ['subject' => $subject]);

    expect($html)->toContain('data-videocore-type="'.$type.'"')
        ->toContain('data-videocore-id="'.$id.'"')
        ->toContain('data-videocore-locale="pl"')
        ->toContain('<button type="button"')
        ->toContain('aria-label="Odtwórz film: Lekcja"')
        ->not->toContain('<iframe')
        ->not->toContain(PlayerFixtures::VIDEO_ID)
        ->not->toContain('videocore.example')
        ->not->toContain('/embed/')
        ->not->toContain('vc_');
})->with(['webinar', 'part', 'element']);

it('emits the script once for several players and the page still holds no video id or VideoCore host', function (): void {
    $webinarId = PlayerFixtures::webinar(PlayerFixtures::videoUrl());
    $partId = PlayerFixtures::part($webinarId, PlayerFixtures::videoUrl('0198c7a2-0000-7000-8000-000000000002'));
    $webinar = Webinar::query()->findOrFail($webinarId);
    $part = WebinarPart::query()->findOrFail($partId);
    PlayerFixtures::viewAs($this, $webinar);

    // Livewire injects the @assets block only into a full HTTP response, so the page is served through a route.
    Route::middleware('web')->get('/player-script-page', fn (): string => Blade::render(
        '<!DOCTYPE html><html><head><title>Page</title></head><body><x-videocore::player context="lesson" :subject="$webinar" /><x-videocore::player context="lesson" :subject="$part" /></body></html>',
        ['webinar' => $webinar, 'part' => $part],
    ));

    $html = $this->get('/player-script-page')->assertOk()->getContent();

    expect(substr_count($html, 'data-videocore-type="'))->toBe(2)
        ->and(substr_count($html, 'window.videoCorePlayerConfig'))->toBe(1)
        ->and(substr_count($html, 'videoCorePlayerAcceptSignatureRequest(event, ctx)'))->toBe(1)
        ->and($html)->toContain('customer\\\\/videocore\\\\/sign') // the sign route, as Js::from() escapes it
        ->not->toContain(PlayerFixtures::VIDEO_ID)
        ->not->toContain('0198c7a2-0000-7000-8000-000000000002')
        ->not->toContain(parse_url(VideoCoreFixtures::URL, PHP_URL_HOST));
});

it('yields the slot for a URL that is not a VideoCore embed, in both contexts', function (): void {
    $webinar = Webinar::query()->findOrFail(PlayerFixtures::webinar('https://player.vimeo.com/video/123'));
    PlayerFixtures::viewAs($this, $webinar);

    $public = (string) $this->blade('<x-videocore::player context="public" :url="$url"><span>host markup</span></x-videocore::player>', ['url' => 'https://www.youtube.com/watch?v=abcdefghijk']);
    $lesson = (string) $this->blade('<x-videocore::player context="lesson" :subject="$webinar"><span>host markup</span></x-videocore::player>', ['webinar' => $webinar]);

    foreach ([$public, $lesson] as $html) {
        expect($html)->toContain('<span>host markup</span>')->not->toContain('<iframe')->not->toContain('data-videocore-player');
    }
});

it('refuses an unknown context and a lesson without a host subject', function (string $template, string $message): void {
    expect(fn () => $this->blade($template, ['url' => PlayerFixtures::videoUrl()]))->toThrow(ViewException::class, $message);
})->with([
    'context' => ['<x-videocore::player context="auto" :url="$url" />', 'must be "public" or "lesson"'],
    'missing context' => ['<x-videocore::player :url="$url" />', 'needs a context attribute'],
    'empty context' => ['<x-videocore::player context="" :url="$url" />', 'needs a context attribute'],
    'subject' => ['<x-videocore::player context="lesson" :url="$url" />', 'needs a webinar, webinar part or webinar part element model'],
]);
