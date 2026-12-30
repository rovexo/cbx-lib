<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * Nothing to show: a status and maybe headers. The answer to a call that only reports "done" (204), and
 * what the kernel gives for a request that names neither a controller nor a view (200: the host shows its
 * page without a part of ConfigBox).
 */
class EmptyResponse extends Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(int $status = 204, array $headers = [])
    {
        parent::__construct('', $status, $headers);
    }
}
