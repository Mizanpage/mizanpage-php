<?php

declare(strict_types=1);

namespace Mizanpage\Exception;

/**
 * A webhook whose signature does not match, or whose timestamp is too old.
 */
final class WebhookVerificationException extends \RuntimeException
{
}
