<?php

declare(strict_types=1);

namespace Core45\VideoCore\Console\Webhooks;

use RuntimeException;

/**
 * A webhook command refused to run for a reason found on this machine, before any request: the message
 * is one plain sentence for the shop owner.
 */
final class WebhookCommandRefused extends RuntimeException {}
