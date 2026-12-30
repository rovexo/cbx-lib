<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\BuyingCompanies;

use ConfigboxMachineAccess;
use Exception;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * Ends what lets machines act as somebody who left their company: their API keys, their AI agent connections
 * (access and refresh tokens, codes not yet exchanged, their own machine clients) and their personal system
 * accesses.
 *
 * Their company's systems are not theirs and are left alone. Their shop login stays theirs as well.
 */
class MachineAccessEnd
{
    public function __construct(protected Database $database, protected SchemaReader $schema)
    {
    }

    /**
     * @param array<array-key, int> $customerIds Ids of the people's customer records (`#__cbx_users`); what
     *                                           is 0 is left out
     */
    #[LegacyName('ConfigboxCommerce2Mandate::endMachineAccessOf')]
    public function endAccessOf(array $customerIds): void
    {
        $customerIds = \array_values(\array_filter($customerIds));

        if ($customerIds === []) {
            return;
        }

        if ($this->schema->hasTable('#__cbx_machine_access')) {
            $accessIds = $this->database->getColumn(
                "SELECT `id` FROM `#__cbx_machine_access` WHERE `kind` = 'personal' AND `owner_cb_user_id` IN (:users) AND `status` IN ('active', 'pending')",
                ['users' => $customerIds]
            );

            foreach ($accessIds as $accessId) {
                try {
                    $this->revokeAccess((int) $accessId);
                } catch (Exception $e) {
                    KLog::log('Could not end system access ' . (int) $accessId . ': ' . $e->getMessage(), 'error');
                }
            }
        }

        $this->database->run('UPDATE `#__cbx_api_tokens` SET `revoked` = 1 WHERE `cb_user_id` IN (:users) AND `revoked` = 0', ['users' => $customerIds]);
        $this->database->run('UPDATE `#__cbx_oauth_refresh_tokens` SET `revoked` = 1 WHERE `cb_user_id` IN (:users) AND `revoked` = 0', ['users' => $customerIds]);
        $this->database->run('UPDATE `#__cbx_oauth_auth_codes` SET `used` = 1 WHERE `cb_user_id` IN (:users) AND `used` = 0', ['users' => $customerIds]);
        $this->database->run('UPDATE `#__cbx_oauth_clients` SET `revoked` = 1 WHERE `cb_user_id` IN (:users) AND `client_secret_hash` IS NOT NULL', ['users' => $customerIds]);
    }

    /**
     * Ends one of the person's own system accesses, as the store.
     *
     * @throws Exception When the access cannot be ended
     */
    protected function revokeAccess(int $accessId): void
    {
        ConfigboxMachineAccess::revoke($accessId, 'store');
    }
}
