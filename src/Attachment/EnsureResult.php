<?php

declare(strict_types=1);

namespace Core45\VideoCore\Attachment;

/**
 * The outcome of {@see VideoAttachment::ensurePlayable()}: `added` lists the origins that got a new rule,
 * `message` is a translated explanation when it failed.
 */
final readonly class EnsureResult
{
    /**
     * @param  list<string>  $added
     */
    public function __construct(
        public bool $ok,
        public array $added = [],
        public ?string $message = null,
    ) {}
}
