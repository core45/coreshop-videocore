<?php

declare(strict_types=1);

use Core45\VideoCore\Contracts\LessonAccess;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\Checks\DripReleaseCheck;
use Core45\VideoCore\Doctor\Checks\LessonAccessCheck;
use Core45\VideoCore\Doctor\CheckStatus;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Host\ContentCatalogue;
use Core45\VideoCore\Player\LessonSubject;
use Core45\VideoCore\Player\LessonSubjectType;
use Core45\VideoCore\Tests\Fixtures\FakeReleaseService;
use Core45\VideoCore\Tests\Fixtures\Models\User;
use Core45\VideoCore\Tests\Fixtures\Models\WebinarPart;
use Core45\VideoCore\Tests\Fixtures\Shop;
use Core45\VideoCore\Tests\Fixtures\SubclassedWebinarPart;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

function lessonAccessDoctor(): CheckResult
{
    return resolve(LessonAccessCheck::class)->run(resolve(DoctorContext::class));
}

it('refuses every enrolment when the configured denied column is missing, and the doctor fails', function (): void {
    config(['videocore.lesson_access.enrolment.denied_column' => 'no_such_column']);
    $user = Shop::customer();
    $webinar = Shop::webinar();
    Shop::enrol($user, $webinar);

    expect(allows($user, $webinar))->toBeFalse()
        ->and(lessonAccessDoctor()->status)->toBe(CheckStatus::Fail)
        ->and(lessonAccessDoctor()->detail)->toContain('no_such_column');
});

it('skips the denied check only when the shop sets it to null on a table without that column', function (): void {
    Schema::table('user_webinar', function (Blueprint $table): void {
        $table->dropColumn('access_denied');
    });
    config(['videocore.lesson_access.enrolment.denied_column' => null]);
    $user = Shop::customer();
    $webinar = Shop::webinar();
    DB::table('user_webinar')->insert(['user_id' => $user->id, 'webinar_id' => $webinar->id]);

    expect(allows($user, $webinar))->toBeTrue()
        ->and(lessonAccessDoctor()->status)->toBe(CheckStatus::Ok)
        ->and(lessonAccessDoctor()->detail)->toContain('denied column off');
});

it('enforces active, denied and drip when a published config defines only lesson_access.enrolment', function (): void {
    // A published config file is merged one level deep, so this replaces the whole lesson_access array.
    config(['videocore.lesson_access' => ['enrolment' => ['table' => 'user_webinar']]]);
    Shop::addDripColumn();
    $user = Shop::customer();
    $denied = Shop::customer();
    $webinar = Shop::webinar();
    $inactive = Shop::part($webinar, active: false);
    $part = Shop::part($webinar);
    Shop::enrol($user, $webinar);
    Shop::enrol($denied, $webinar, accessDenied: true);

    expect(allows($user, $webinar))->toBeTrue()
        ->and(allows($user, $inactive))->toBeFalse()
        ->and(allows($user, Shop::element($part, active: false)))->toBeFalse()
        ->and(allows($denied, $webinar))->toBeFalse()
        ->and(allows($user, $part))->toBeFalse()
        ->and(allows($user, Shop::element($part)))->toBeFalse();

    config(['videocore.lesson_access.release_service' => FakeReleaseService::class]);
    FakeReleaseService::$unlocked = [$user->id => [$part->id]];

    expect(allows($user, $part))->toBeTrue()
        ->and(allows($user, $inactive))->toBeFalse()
        ->and(allows($denied, $part))->toBeFalse();
});

it('reports the effective settings, defaults included, in the doctor', function (): void {
    config(['videocore.lesson_access' => []]);

    $result = lessonAccessDoctor();

    expect($result->status)->toBe(CheckStatus::Ok)
        ->and($result->detail)->toContain('enrolment user_webinar(user_id, webinar_id)')
        ->toContain('denied column access_denied')
        ->toContain('webinar_part_element=active')
        ->toContain('drip column webinar_release_step_id')
        ->toContain('release service auto');
});

it('fails the doctor when a check is switched off while its column exists', function (string $key, ?Closure $arrange, string $needle): void {
    $arrange?->__invoke();
    config(['videocore.lesson_access.'.$key => null]);

    $result = lessonAccessDoctor();

    expect($result->status)->toBe(CheckStatus::Fail)
        ->and($result->detail)->toContain($needle);
})->with([
    'denied column' => ['enrolment.denied_column', null, 'access_denied'],
    'active column of the part' => ['active_columns.webinar_part', null, 'active_columns.webinar_part'],
    'drip column' => ['release_column', fn () => Shop::addDripColumn(), 'webinar_release_step_id'],
]);

it('refuses everything on an unusable setting and the doctor names it', function (): void {
    config(['videocore.lesson_access.active_columns.webinar' => '']);
    $user = Shop::customer();
    $webinar = Shop::webinar();
    Shop::enrol($user, $webinar);

    expect(allows($user, $webinar))->toBeFalse()
        ->and(lessonAccessDoctor()->status)->toBe(CheckStatus::Fail)
        ->and(lessonAccessDoctor()->detail)->toContain('active_columns.webinar');
});

it('fails the doctor when an active column is configured but missing', function (): void {
    config(['videocore.lesson_access.active_columns.webinar' => 'published']);

    expect(lessonAccessDoctor()->status)->toBe(CheckStatus::Fail)
        ->and(lessonAccessDoctor()->detail)->toContain('published');
});

describe('lesson catalogue', function (): void {
    it('refuses every lesson subject and fails the doctor when the chain is not element, part, webinar', function (array $override, string $needle): void {
        $user = Shop::customer();
        $webinar = Shop::webinar();
        $part = Shop::part($webinar);
        $element = Shop::element($part);
        Shop::enrol($user, $webinar);
        config($override);

        $result = lessonAccessDoctor();

        $access = resolve(LessonAccess::class);

        expect($access->allows($user, new LessonSubject(LessonSubjectType::Webinar, $webinar->id)))->toBeFalse()
            ->and($access->allows($user, new LessonSubject(LessonSubjectType::Part, $part->id)))->toBeFalse()
            ->and($access->allows($user, new LessonSubject(LessonSubjectType::Element, $element->id)))->toBeFalse()
            ->and($result->status)->toBe(CheckStatus::Fail)
            ->and($result->detail)->toContain($needle);
    })->with([
        'element hangs on the webinar' => [['videocore.content.webinar_part_element.parent' => 'webinar', 'videocore.content.webinar_part_element.parent_key' => 'webinar_part_id'], 'webinar_part_element.parent'],
        'part without a parent' => [['videocore.content.webinar_part.parent' => null], 'webinar_part.parent'],
        'part without a parent key' => [['videocore.content.webinar_part.parent_key' => null], 'parent_key'],
        'webinar with a parent' => [['videocore.content.webinar.parent' => 'webinar_part'], 'webinar.parent'],
        'part switched off under an element' => [['videocore.content.webinar_part' => null], 'its parent type webinar_part'],
        'one class for two types' => [['videocore.content.webinar_part_element.model' => WebinarPart::class], 'must be distinct'],
        'a subclass' => [['videocore.content.webinar_part_element.model' => SubclassedWebinarPart::class], 'must be distinct'],
        'webinar model missing under existing part' => [['videocore.content.webinar.model' => 'App\\Missing\\Webinar'], 'the model of webinar does not'],
    ]);

    it('keeps the catalogue valid with the element type switched off', function (): void {
        $user = Shop::customer();
        $webinar = Shop::webinar();
        Shop::enrol($user, $webinar);
        config(['videocore.content.webinar_part_element' => null]);

        expect(ContentCatalogue::lessonProblems())->toBe([])
            ->and(allows($user, $webinar))->toBeTrue()
            ->and(allows($user, Shop::part($webinar)))->toBeTrue();
    });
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
