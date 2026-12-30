<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Connections;

use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * A customer gives one of THEIR agents a name.
 */
class ConnectionNames
{
    public function __construct(protected Database $database, protected SchemaReader $schema, protected AgentConnections $connections)
    {
    }

    /**
     * @param int $tokenId The connection's handle on the page: its newest token
     * @param int $customerId The customer who renames it
     * @param string $name As typed
     * @return bool Whether a connection of theirs was renamed; false for a token that is not theirs or not
     *              there
     * @throws KenedoValidationException For no name, one that is too long, and one another of their agents
     *                                   has (field `agent_name`)
     */
    #[LegacyName('ConfigboxAgentAccess::renameConnection')]
    public function rename(int $tokenId, int $customerId, string $name): bool
    {
        $token = $this->database->getRow(
            'SELECT `id`, `name`, `client_id`, `cb_user_id` FROM `#__cbx_api_tokens` WHERE `id` = :id AND `cb_user_id` = :user',
            ['id' => $tokenId, 'user' => $customerId]
        );

        if ($token === null || $customerId <= 0) {
            return false;
        }

        $name = $this->clean($name);

        if ($name === '') {
            throw $this->refusal(KText::_('AGENT_NAME_MISSING', 'Please give the agent a name.'));
        }

        if (\mb_strlen($name) > AgentConnections::NAME_MAX_LENGTH) {
            throw $this->refusal(\sprintf(KText::_('AGENT_NAME_TOO_LONG', 'Please use at most %s characters.'), AgentConnections::NAME_MAX_LENGTH));
        }

        $connection = Row::of($this->connections->ensure(new KenedoObject([
            'id' => (int) $token['id'],
            'name' => $token['name'],
            'client_id' => $token['client_id'],
            'cb_user_id' => (int) $token['cb_user_id'],
        ])));

        if ($connection === null) {
            return false;
        }

        $taken = (int) $this->database->getValue(
            'SELECT COUNT(*) FROM `#__cbx_agent_connection` WHERE `cb_user_id` = :user AND `id` != :id AND LOWER(`name`) = :name',
            ['user' => $customerId, 'id' => $connection->int('id'), 'name' => \mb_strtolower($name)]
        );

        if ($taken > 0) {
            throw $this->refusal(KText::_('AGENT_NAME_TAKEN', 'Another of your agents has this name already. Please choose another one, so you can tell them apart.'));
        }

        $now = $this->getNow();

        if ($this->schema->hasColumn('#__cbx_agent_connection', 'named_at')) {
            $this->database->run('UPDATE `#__cbx_agent_connection` SET `name` = :name, `named_at` = :named, `updated_at` = :now WHERE `id` = :id', ['name' => $name, 'named' => $now, 'now' => $now, 'id' => $connection->int('id')]);
        } else {
            $this->database->run('UPDATE `#__cbx_agent_connection` SET `name` = :name, `updated_at` = :now WHERE `id` = :id', ['name' => $name, 'now' => $now, 'id' => $connection->int('id')]);
        }

        $this->connections->forgetOne($connection->string('connection_key'));

        return true;
    }

    /**
     * @param string $name What somebody typed as an agent's name
     * @return string Without markup, control characters and runs of spaces; '' for nothing usable
     */
    #[LegacyName('ConfigboxAgentAccess::cleanName')]
    public function clean(string $name): string
    {
        return \trim((string) \preg_replace('/\s+/u', ' ', (string) \preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', \strip_tags($name))));
    }

    protected function refusal(string $message): KenedoValidationException
    {
        return new KenedoValidationException($message, [['field' => 'agent_name', 'label' => 'agent_name', 'message' => $message]]);
    }

    /**
     * @return string The time of the request, as the tables store it
     */
    protected function getNow(): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly('now', 'datetime');
    }
}
