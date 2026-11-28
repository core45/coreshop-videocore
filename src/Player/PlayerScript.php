<?php

declare(strict_types=1);

namespace Core45\VideoCore\Player;

/**
 * The lesson player's JavaScript, inlined once per page (no build step, nothing to publish). It is a .cjs
 * file so node can load its pure functions in the tests whatever "type" the host's package.json has.
 */
final class PlayerScript
{
    public static function path(): string
    {
        return dirname(__DIR__, 2).'/resources/views/player/player.cjs';
    }

    public static function source(): string
    {
        return (string) file_get_contents(self::path());
    }
}
