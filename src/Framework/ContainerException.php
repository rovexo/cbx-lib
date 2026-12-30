<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework;

use RuntimeException;

/**
 * A service cannot be made: no such class, a constructor the container cannot fill, a circle.
 */
class ContainerException extends RuntimeException
{
}
