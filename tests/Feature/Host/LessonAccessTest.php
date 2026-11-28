<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\LessonAccess;
use Core45\VideoCore\Doctor\Checks\DripReleaseCheck;
use Core45\VideoCore\Doctor\CheckStatus;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Player\LessonSubject;
use Core45\VideoCore\Player\LessonSubjectType;
use Core45\VideoCore\Tests\Fixtures\FakeReleaseService;
use Core45\VideoCore\Tests\Fixtures\Models\User;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPart;
use Core45\VideoCore\Tests\Fixtures\Shop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

function allows(User $user, Model $subject): bool
{
    $lessonSubject = LessonSubject::fromModel($subject);

    expect($lessonSubject)->not->toBeNull();

    return resolve(LessonAccess::class)->allows($user, $lessonSubject);
}

beforeEach(function (): void {
    FakeReleaseService::reset();
});

it('allows an enrolled customer every active subject of the webinar', function (): void {
    $user = Shop::customer();
    $webinar = Shop::webinar();
    $part = Shop::part($webinar);
    $element = Shop::element($part);
    Shop::enrol($user, $webinar);

    expect(allows($user, $webinar))->toBeTrue()
        ->and(allows($user, $part))->toBeTrue()
        ->and(allows($user, $element))->toBeTrue();
});

it('refuses a customer who is not enrolled', function (): void {
    $user = Shop::customer();
    $other = Shop::customer();
    $webinar = Shop::webinar();
    $part = Shop::part($webinar);
    Shop::enrol($other, $webinar);
    Shop::enrol($user, Shop::webinar());

    expect(allows($user, $webinar))->toBeFalse()
        ->and(allows($user, $part))->toBeFalse()
        ->and(allows($user, Shop::element($part)))->toBeFalse();
});

it('refuses an enrolment whose access was denied', function (): void {
    $user = Shop::customer();
    $webinar = Shop::webinar();
    $part = Shop::part($webinar);
    Shop::enrol($user, $webinar, accessDenied: true);

    expect(allows($user, $webinar))->toBeFalse()
        ->and(allows($user, $part))->toBeFalse();
});

it('ignores the denied column when the shop has none', function (): void {
    config(['videocore.lesson_access.enrolment.denied_column' => 'no_such_column']);
    $user = Shop::customer();
    $webinar = Shop::webinar();
    Shop::enrol($user, $webinar, accessDenied: true);

    expect(allows($user, $webinar))->toBeTrue();
});

it('refuses an inactive webinar and everything in it', function (): void {
    $user = Shop::customer();
    $webinar = Shop::webinar(active: false);
    $part = Shop::part($webinar);
    $element = Shop::element($part);
    Shop::enrol($user, $webinar);

    expect(allows($user, $webinar))->toBeFalse()
        ->and(allows($user, $part))->toBeFalse()
        ->and(allows($user, $element))->toBeFalse();
});

it('refuses an inactive part and an active element under it', function (): void {
    $user = Shop::customer();
    $webinar = Shop::webinar();
    $part = Shop::part($webinar, active: false);
    $element = Shop::element($part, active: true);
    Shop::enrol($user, $webinar);

    expect(allows($user, $webinar))->toBeTrue()
        ->and(allows($user, $part))->toBeFalse()
        ->and(allows($user, $element))->toBeFalse();
});

it('refuses an inactive element', function (): void {
    $user = Shop::customer();
    $webinar = Shop::webinar();
    $part = Shop::part($webinar);
    Shop::enrol($user, $webinar);

    expect(allows($user, Shop::element($part, active: false)))->toBeFalse()
        ->and(allows($user, $part))->toBeTrue();
});

it('skips an active check whose column is configured as null', function (): void {
    config(['videocore.lesson_access.active_columns.webinar' => null]);
    $user = Shop::customer();
    $webinar = Shop::webinar(active: false);
    Shop::enrol($user, $webinar);

    expect(allows($user, $webinar))->toBeTrue();
});

it('refuses an unresolvable subject', function (): void {
    $user = Shop::customer();
    $webinar = Shop::webinar();
    $part = Shop::part($webinar);
    $element = Shop::element($part);
    Shop::enrol($user, $webinar);
    DB::table('webinar_parts')->where('id', $part->id)->delete();

    $access = resolve(LessonAccess::class);

    expect($access->allows($user, new LessonSubject(LessonSubjectType::Part, 999_999)))->toBeFalse()
        ->and($access->allows($user, new LessonSubject(LessonSubjectType::Element, $element->id)))->toBeFalse()
        ->and($access->allows($user, new LessonSubject(LessonSubjectType::Webinar, $webinar->id)))->toBeTrue();
});

it('refuses a subject type that the shop switched off', function (): void {
    $user = Shop::customer();
    $webinar = Shop::webinar();
    $part = Shop::part($webinar);
    Shop::enrol($user, $webinar);
    config(['videocore.content.webinar_part_element' => null]);

    expect(resolve(LessonAccess::class)->allows($user, new LessonSubject(LessonSubjectType::Element, Shop::element($part)->id)))->toBeFalse();
});

describe('drip release', function (): void {
    beforeEach(function (): void {
        Shop::addDripColumn();
        config(['videocore.lesson_access.release_service' => FakeReleaseService::class]);
    });

    it('refuses a locked part and its elements, and allows an unlocked one', function (): void {
        $user = Shop::customer();
        $webinar = Shop::webinar();
        $locked = Shop::part($webinar);
        $unlocked = Shop::part($webinar);
        Shop::enrol($user, $webinar);
        FakeReleaseService::$unlocked = [$user->id => [$unlocked->id]];

        expect(allows($user, $locked))->toBeFalse()
            ->and(allows($user, Shop::element($locked)))->toBeFalse()
            ->and(allows($user, $unlocked))->toBeTrue()
            ->and(allows($user, Shop::element($unlocked)))->toBeTrue()
            ->and(allows($user, $webinar))->toBeTrue();
    });

    it('asks the release service with the user model and the part model', function (): void {
        $user = Shop::customer();
        $webinar = Shop::webinar();
        $part = Shop::part($webinar);
        Shop::enrol($user, $webinar);

        allows($user, Shop::element($part));

        expect(FakeReleaseService::$calls)->toHaveCount(1)
            ->and(FakeReleaseService::$calls[0]['user']->is($user))->toBeTrue()
            ->and(FakeReleaseService::$calls[0]['part'])->toBeInstanceOf(WebinarPart::class)
            ->and(FakeReleaseService::$calls[0]['part']->is($part))->toBeTrue();
    });

    it('does not ask the release service before enrolment and active flags pass', function (): void {
        $user = Shop::customer();
        $part = Shop::part(Shop::webinar());

        expect(allows($user, $part))->toBeFalse()
            ->and(FakeReleaseService::$calls)->toBe([]);
    });

    it('detects the release service among the auto candidates', function (): void {
        config([
            'videocore.lesson_access.release_service' => 'auto',
            'videocore.lesson_access.release_service_candidates' => ['App\\Missing\\ReleaseService', FakeReleaseService::class],
        ]);
        $user = Shop::customer();
        $webinar = Shop::webinar();
        $part = Shop::part($webinar);
        Shop::enrol($user, $webinar);
        FakeReleaseService::$unlocked = [$user->id => [$part->id]];

        expect(allows($user, $part))->toBeTrue()
            ->and(FakeReleaseService::$calls)->toHaveCount(1);
    });

    it('refuses when the release service throws', function (): void {
        $user = Shop::customer();
        $webinar = Shop::webinar();
        $part = Shop::part($webinar);
        Shop::enrol($user, $webinar);
        FakeReleaseService::$unlocked = [$user->id => [$part->id]];
        FakeReleaseService::$throws = true;

        expect(allows($user, $part))->toBeFalse();
    });

    it('fails closed for parts and elements when no release service resolves', function (?string $service): void {
        config(['videocore.lesson_access.release_service' => $service]);
        $user = Shop::customer();
        $webinar = Shop::webinar();
        $part = Shop::part($webinar);
        Shop::enrol($user, $webinar);

        expect(allows($user, $part))->toBeFalse()
            ->and(allows($user, Shop::element($part)))->toBeFalse()
            ->and(allows($user, $webinar))->toBeTrue();

        $result = resolve(DripReleaseCheck::class)->run(resolve(DoctorContext::class));

        expect($result->status)->toBe(CheckStatus::Fail)
            ->and($result->detail)->toContain('webinar_release_step_id');
    })->with([
        'auto without candidates' => ['auto'],
        'switched off' => [null],
        'a class that does not exist' => ['App\\Missing\\ReleaseService'],
    ]);
});

it('passes the doctor without the drip column, and names the service with it', function (): void {
    expect(resolve(DripReleaseCheck::class)->run(resolve(DoctorContext::class))->status)->toBe(CheckStatus::Ok);

    Shop::addDripColumn();
    config(['videocore.lesson_access.release_service' => FakeReleaseService::class]);

    $result = resolve(DripReleaseCheck::class)->run(resolve(DoctorContext::class));

    expect($result->status)->toBe(CheckStatus::Ok)
        ->and($result->detail)->toContain(FakeReleaseService::class);
});
