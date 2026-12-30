<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

use RuntimeException;

/**
 * What was typed cannot be used. The text is for the person who typed it; the command ends with exit code 1.
 */
class WrongInput extends RuntimeException
{
}
