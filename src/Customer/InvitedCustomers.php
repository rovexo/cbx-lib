<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use ConfigboxInvitationHelper;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Http\Link as KLink;

/**
 * What customers and people of sales partners were invited to, once they have accepted.
 */
class InvitedCustomers
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * Where the person starts: the partner area, the company's account or their own.
     */
    public function getStartUrl(int $customerId): string
    {
        $id = (int) $this->database->getValue('SELECT `id` FROM `#__cbx_invitation` WHERE `cb_user_id` = :customer ORDER BY `id` DESC LIMIT 1', ['customer' => $customerId]);
        $invitation = ($id !== 0) ? ConfigboxInvitationHelper::getInvitation($id) : null;
        $link = ($invitation !== null) ? (string) ConfigboxInvitationHelper::getLandingLink($invitation) : 'index.php?option=com_configbox&view=user';

        return (string) KLink::getRoute($link, false);
    }
}
