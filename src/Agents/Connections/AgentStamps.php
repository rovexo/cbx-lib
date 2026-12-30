<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Connections;

use KenedoTimeHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Sales\Commerce\ChangeTimes\DocumentChangeTimes;

/**
 * Writes on a quote or an order which AI agent raised it: the agent of the request (ActingAgent). Nothing is
 * written while a person acts.
 */
class AgentStamps
{
    /** The tables that take a stamp, and what the document is called when it is touched */
    protected const DOCUMENTS = ['#__cbx_quote' => 'quote', '#__cbx_order' => 'order'];

    public function __construct(
        protected Database $database,
        protected SchemaReader $schema,
        protected ActingAgent $actingAgent,
        protected DocumentChangeTimes $changeTimes
    ) {
    }

    /**
     * @param string $table `#__cbx_quote` or `#__cbx_order`; nothing is written to any other
     * @param int $id The document
     * @param bool $accepting For a quote: the agent asks to turn it into an order now
     */
    #[LegacyName('ConfigboxAgentAccess::stamp')]
    public function stamp(string $table, int $id, bool $accepting = false): void
    {
        $agent = $this->actingAgent->get();

        if ($agent === null || !isset(self::DOCUMENTS[$table]) || !$this->schema->hasColumn($table, 'agent_label')) {
            return;
        }

        $withTime = ($accepting && $table === '#__cbx_quote');

        $values = [
            'client' => ($agent['clientId'] !== '') ? $agent['clientId'] : null,
            'token' => $agent['tokenId'],
            'label' => \mb_substr($agent['label'], 0, 255),
            'id' => $id,
        ];

        if ($withTime) {
            $values['now'] = $this->getNow();
        }

        $this->database->run(
            'UPDATE `' . $table . '` SET `agent_client_id` = :client, `agent_token_id` = :token, `agent_label` = :label' . ($withTime ? ', `agent_accepted_at` = :now' : '') . ' WHERE `id` = :id',
            $values
        );

        $this->touch(self::DOCUMENTS[$table], $id);
    }

    /**
     * Says that the document changed (its `updated_at`, which the API's change lists read).
     *
     * @param string $type quote or order
     */
    protected function touch(string $type, int $id): void
    {
        $this->changeTimes->touchDocuments($type, $id);
    }

    /**
     * @return string The time of the request, as the tables store it
     */
    protected function getNow(): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly('now', 'datetime');
    }
}
