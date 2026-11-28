<?php

declare(strict_types=1);

use Core45\VideoCore\Player\PlayerView;
use Core45\VideoCore\Tests\Fixtures\FakeReleaseService;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPart;
use Core45\VideoCore\Tests\Fixtures\Shop;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

const LESSON_SECRET = 'vcsk_lesson_test_secret_0123456789abcdef';

function configureLessons(?string $secret = null): void
{
    config([
        'videocore.url' => Shop::VIDEOCORE_URL,
        'videocore.api_key' => 'vcak_0198c7a2-0000-7000-8000-0000000000ee_'.str_repeat('a', 64),
        'videocore.embed_secret' => $secret,
        'videocore.sign.mode' => 'auto',
        'videocore.origins' => ['https://shop.example'],
    ]);
}

beforeEach(function (): void {
    FakeReleaseService::reset();
});

describe('level 1 (no signing)', function (): void {
    beforeEach(fn () => configureLessons());

    it('renders the plain iframe for an enrolled customer, with type and id', function (): void {
        $user = Shop::customer();
        $webinar = Shop::webinar();
        $part = Shop::part($webinar, Shop::videoUrl());
        Shop::enrol($user, $webinar);
        $this->actingAs($user);

        $view = PlayerView::make('lesson', null, $part, 'pl');

        expect($view->mode)->toBe(PlayerView::MODE_PLAIN)
            ->and($view->src)->toBe(Shop::videoUrl())
            ->and($view->type)->toBe('part')
            ->and($view->id)->toBe($part->id)
            ->and($view->locale)->toBe('pl');
    });

    it('renders nothing for a customer the access rule refuses', function (callable $arrange): void {
        $user = Shop::customer();
        $part = $arrange($user);
        $this->actingAs($user);

        $view = PlayerView::make('lesson', null, $part, 'pl');
        $html = Blade::render('<x-videocore::player context="lesson" :subject="$subject">fallback markup</x-videocore::player>', ['subject' => $part]);

        expect($view->mode)->toBe(PlayerView::MODE_NONE)
            ->and($view->src)->toBeNull()
            ->and($html)->not->toContain('iframe')
            ->and($html)->not->toContain(Shop::VIDEO_ID)
            ->and($html)->not->toContain('fallback markup')
            ->and($html)->not->toContain('data-videocore-player');
    })->with([
        'not enrolled' => [fn ($user): WebinarPart => Shop::part(Shop::webinar(), Shop::videoUrl())],
        'access denied' => [function ($user): WebinarPart {
            $webinar = Shop::webinar();
            Shop::enrol($user, $webinar, accessDenied: true);

            return Shop::part($webinar, Shop::videoUrl());
        }],
        'inactive part' => [function ($user): WebinarPart {
            $webinar = Shop::webinar();
            Shop::enrol($user, $webinar);

            return Shop::part($webinar, Shop::videoUrl(), active: false);
        }],
        'drip locked' => [function ($user): WebinarPart {
            Shop::addDripColumn();
            config(['videocore.lesson_access.release_service' => FakeReleaseService::class]);
            $webinar = Shop::webinar();
            Shop::enrol($user, $webinar);

            return Shop::part($webinar, Shop::videoUrl());
        }],
        'drip column without a service' => [function ($user): WebinarPart {
            Shop::addDripColumn();
            $webinar = Shop::webinar();
            Shop::enrol($user, $webinar);

            return Shop::part($webinar, Shop::videoUrl());
        }],
    ]);

    it('renders nothing for a guest', function (): void {
        $part = Shop::part(Shop::webinar(), Shop::videoUrl());

        expect(PlayerView::make('lesson', null, $part, 'pl')->mode)->toBe(PlayerView::MODE_NONE);
    });

    it('keeps the slot for a value that is not a VideoCore URL, for a customer the rule allows', function (): void {
        $user = Shop::customer();
        $webinar = Shop::webinar();
        $part = Shop::part($webinar, 'https://player.vimeo.com/video/1');
        Shop::enrol($user, $webinar);
        $this->actingAs($user);

        $view = PlayerView::make('lesson', null, $part, 'pl');

        expect($view->mode)->toBe(PlayerView::MODE_SLOT)
            ->and($view->type)->toBe('part')
            ->and($view->id)->toBe($part->id);
    });

    it('renders nothing, not even the slot, for a refused viewer of a lesson that is not on VideoCore', function (bool $signedIn): void {
        $part = Shop::part(Shop::webinar(), 'https://player.vimeo.com/video/1');

        if ($signedIn) {
            $this->actingAs(Shop::customer());
        }

        $view = PlayerView::make('lesson', null, $part, 'pl');
        $html = Blade::render('<x-videocore::player context="lesson" :subject="$subject"><iframe src="https://player.vimeo.com/video/1"></iframe></x-videocore::player>', ['subject' => $part]);

        expect($view->mode)->toBe(PlayerView::MODE_NONE)
            ->and($html)->not->toContain('vimeo')
            ->and($html)->not->toContain('iframe');
    })->with(['guest' => [false], 'not enrolled' => [true]]);
});

describe('level 2 (signing)', function (): void {
    beforeEach(fn () => configureLessons(LESSON_SECRET));

    it('renders the placeholder for an enrolled customer and nothing for a refused one', function (): void {
        $user = Shop::customer();
        $webinar = Shop::webinar();
        $part = Shop::part($webinar, Shop::videoUrl());
        $this->actingAs($user);

        expect(PlayerView::make('lesson', null, $part, 'pl')->mode)->toBe(PlayerView::MODE_NONE);

        Shop::enrol($user, $webinar);

        $view = PlayerView::make('lesson', null, $part, 'pl');

        expect($view->mode)->toBe(PlayerView::MODE_PLACEHOLDER)
            ->and($view->src)->toBeNull()
            ->and($view->type)->toBe('part')
            ->and($view->id)->toBe($part->id);
    });

    it('refuses to sign a drip-locked part and its element', function (): void {
        Shop::addDripColumn();
        config(['videocore.lesson_access.release_service' => FakeReleaseService::class]);
        $user = Shop::customer();
        $webinar = Shop::webinar();
        $part = Shop::part($webinar, Shop::videoUrl());
        $element = Shop::element($part, Shop::videoUrl());
        Shop::enrol($user, $webinar);

        $this->actingAs($user)
            ->withHeader('Origin', 'https://shop.example')
            ->postJson('https://shop.example/customer/videocore/sign', ['type' => 'part', 'id' => $part->id, 'locale' => 'pl'])
            ->assertNotFound();
        $this->postJson('https://shop.example/customer/videocore/sign', ['type' => 'element', 'id' => $element->id, 'locale' => 'pl'])
            ->assertNotFound();

        FakeReleaseService::$unlocked = [$user->id => [$part->id]];

        $this->postJson('https://shop.example/customer/videocore/sign', ['type' => 'part', 'id' => $part->id, 'locale' => 'pl'])
            ->assertOk()
            ->assertJsonStructure(['url', 'expires']);
    });

    it('refuses to sign for an unresolvable subject', function (): void {
        $this->actingAs(Shop::customer())
            ->withHeader('Origin', 'https://shop.example')
            ->postJson('https://shop.example/customer/videocore/sign', ['type' => 'element', 'id' => 424242, 'locale' => 'pl'])
            ->assertNotFound();
    });

    it('serves the placeholder, its stage and the player script in a full page response', function (): void {
        Route::middleware('web')->get('videocore-test/lesson/{part}', fn (string $part) => view('lesson', ['subject' => WebinarPart::query()->findOrFail((int) $part)]));
        $user = Shop::customer();
        $webinar = Shop::webinar();
        $part = Shop::part($webinar, Shop::videoUrl());
        Shop::enrol($user, $webinar);

        $html = $this->actingAs($user)->get('videocore-test/lesson/'.$part->id)->assertOk()->getContent();

        expect($html)->toContain('wire:key="videocore-player-part-'.$part->id.'"')
            ->and($html)->toContain('data-videocore-stage')
            ->and($html)->toContain('data-videocore-type="part"')
            ->and($html)->toContain('window.videoCorePlayerConfig')
            ->and(str_replace('\\', '', (string) $html))->toContain('/customer/videocore/sign')
            ->and($html)->not->toContain(Shop::VIDEO_ID);

        $head = substr((string) $html, 0, (int) strpos((string) $html, '</head>'));

        expect($head)->toContain('window.videoCorePlayerConfig');
    });
});
