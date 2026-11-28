<?php

declare(strict_types=1);

use Core45\VideoCore\Listeners\ForgetUsedInOnContentChange;
use Core45\VideoCore\Tests\Fixtures\Models\Post;
use Core45\VideoCore\VideoCoreServiceProvider;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Event;

it('registers model listeners without building them and builds one only when its model event fires', function (): void {
    $dispatcher = new Dispatcher(app());
    app()->instance('events', $dispatcher);
    Event::clearResolvedInstance('events');

    $constructed = 0;
    app()->resolving(ForgetUsedInOnContentChange::class, function () use (&$constructed): void {
        $constructed++;
    });

    $register = new ReflectionMethod(VideoCoreServiceProvider::class, 'registerModelListeners');
    $register->invoke(new VideoCoreServiceProvider(app()));

    expect($constructed)->toBe(0)
        ->and($dispatcher->hasListeners('eloquent.saved: '.Post::class))->toBeTrue();

    Event::dispatch('eloquent.saved: '.Post::class, new Post);

    expect($constructed)->toBe(1);
});
