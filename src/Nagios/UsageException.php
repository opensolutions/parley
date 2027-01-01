<?php

declare(strict_types=1);

namespace Parley\Nagios;

/**
 * The command was not used properly. The message is for whoever wrote the command definition.
 */
final class UsageException extends \InvalidArgumentException
{
}
