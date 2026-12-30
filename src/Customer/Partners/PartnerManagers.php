<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Which regional sales manager looks after a sales partner.
 */
class PartnerManagers
{
    public function __construct(protected Database $database, protected Partners $partners)
    {
    }

    /**
     * Names the regional sales manager who looks after a partner.
     *
     * @param int $managerId 0 for nobody
     * @throws KenedoValidationException When there is no such manager
     */
    #[LegacyName('ConfigboxCommerce2Partner::setManager')]
    public function assign(int $companyId, int $managerId): void
    {
        if ($managerId !== 0) {
            $found = (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_regional_sales_manager` WHERE `id` = :id', ['id' => $managerId]);

            if ($found === 0) {
                throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_MANAGER_UNKNOWN', 'That regional sales manager does not exist any more. Choose another one.'));
            }
        }

        $this->database->run(
            'UPDATE `#__cbx_company` SET `regional_sales_manager_id` = :manager WHERE `id` = :id',
            ['manager' => ($managerId !== 0) ? $managerId : null, 'id' => $companyId]
        );

        $this->partners->forget();
    }
}
