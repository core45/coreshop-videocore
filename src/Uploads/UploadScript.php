<?php

declare(strict_types=1);

namespace Core45\VideoCore\Uploads;

/**
 * The modal's JavaScript, inlined into the upload partial (no build step, nothing to publish). It is a
 * .cjs file so node can load its pure message filter in the tests whatever "type" the host's package.json has.
 */
final class UploadScript
{
    public static function path(): string
    {
        return dirname(__DIR__, 2).'/resources/views/admin/uploads/upload-modal.cjs';
    }

    public static function source(): string
    {
        return (string) file_get_contents(self::path());
    }
}
