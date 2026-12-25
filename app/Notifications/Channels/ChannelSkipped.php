<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use RuntimeException;

/**
 * A channel that had nothing to do, rather than one that failed.
 *
 * A patient with no phone registered for push, or with push switched off for this kind
 * of event, is not a failure to retry: it is a delivery that was never going to happen.
 * The dispatcher records it as `skipped` with this reason, which is what tells a reader
 * of the table the difference between "we could not" and "there was nobody to tell".
 */
final class ChannelSkipped extends RuntimeException {}
