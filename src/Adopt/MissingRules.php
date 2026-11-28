<?php

declare(strict_types=1);

namespace Core45\VideoCore\Adopt;

/**
 * A video that lacks an embed rule for some of the shop's origins.
 */
final readonly class MissingRules
{
    /**
     * @param  list<string>  $origins
     */
    public function __construct(
        public string $videoId,
        public ?string $title,
        public array $origins,
    ) {}
}
