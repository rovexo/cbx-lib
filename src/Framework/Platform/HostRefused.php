<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use RuntimeException;

/**
 * CBX did not start, because the host does not fit: it was written for another version of the contracts, a
 * required service is missing, or CBX was started by another host already. The message is for whoever runs the
 * site and says what to do.
 */
class HostRefused extends RuntimeException
{
}
