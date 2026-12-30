<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Website;

use ConfigboxRateLimitHelper;

/**
 * How often the staff sign-in on the website may be tried, beside the host's own lock: passwords per user name and per
 * address, codes per user. Limits: helpers/ratelimit.php (`staff_signin`, `signin`, `signin_second_step`).
 */
class StaffLimits
{
    public function allowsPassword(string $userName): bool
    {
        return $this->isWithin('signin', '') && $this->isWithin('staff_signin', 'user:' . \mb_strtolower(\trim($userName)));
    }

    public function allowsSecondStep(int $userId): bool
    {
        return $this->isWithin('signin_second_step', 'staff:' . $userId);
    }

    /**
     * @param string $subject Who is counted; '' for the caller's address
     */
    protected function isWithin(string $limit, string $subject): bool
    {
        return !empty(ConfigboxRateLimitHelper::hit($limit, $subject)['allowed']);
    }
}
