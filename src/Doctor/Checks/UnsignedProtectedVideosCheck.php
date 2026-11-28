<?php

declare(strict_types=1);

namespace Core45\VideoCore\Doctor\Checks;

use Core45\VideoCore\Doctor\Check;
use Core45\VideoCore\Doctor\CheckOrder;
use Core45\VideoCore\Doctor\CheckResult;
use Core45\VideoCore\Doctor\DoctorContext;
use Core45\VideoCore\Embed\EmbedSigning;
use Core45\VideoCore\Models\VideoCoreVideo;
use Core45\VideoCore\Sync\SyncStateStore;

/**
 * The lesson page renders a plain iframe when signing is not offered (no secret and no `server` mode,
 * see EmbedSigning::isOffered()). A mirrored video that requires a signed embed then cannot play for
 * customers. WARN with the number of such videos of the mirrored account.
 */
#[CheckOrder(86)]
final readonly class UnsignedProtectedVideosCheck implements Check
{
    public function __construct(
        private SyncStateStore $state,
        private EmbedSigning $signing,
    ) {}

    public function label(): string
    {
        return 'Protected videos';
    }

    public function run(DoctorContext $context): CheckResult
    {
        if ($this->signing->isOffered()) {
            return CheckResult::ok('lesson embeds are signed, so protected videos can play');
        }

        $accountId = $this->state->snapshot()->accountId;

        if ($accountId === null) {
            return CheckResult::skip('no video has been synced yet');
        }

        $count = VideoCoreVideo::query()
            ->forAccount($accountId)
            ->whereNull('deleted_at_remote')
            ->where('require_signed_embed', true)
            ->count();

        if ($count === 0) {
            return CheckResult::ok('no synced video requires a signed embed');
        }

        return CheckResult::warn($count.' video(s) require a signed embed but the lesson page cannot sign, so customers cannot play them: set VIDEOCORE_EMBED_SECRET, or VIDEOCORE_SIGN_MODE=server with an API key that has embed:sign (abilities cannot be added to an existing key: create a new key with all abilities the shop uses plus embed:sign, put it in VIDEOCORE_API_KEY, run php artisan videocore:doctor, then revoke the old key)');
    }
}
