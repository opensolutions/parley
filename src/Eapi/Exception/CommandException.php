<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Eapi\Exception;

/**
 * The device could not run a command. Usually its version of EOS does not have it, or whatever it is about is not in use.
 */
final class CommandException extends EapiException
{
}
