<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Connections;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Who made a quote or an order, as people read it: the person, and the AI agent where one raised it.
 */
class DocumentAuthors
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @param object $document A quote's or an order's row (agent_token_id, agent_client_id, agent_label)
     * @return string The agent that raised it, by the name its customer gave it; '' when a person did
     */
    #[LegacyName('ConfigboxAgentAccess::getAgentLabel')]
    public function getAgentLabel(object $document): string
    {
        $values = new Row(\get_object_vars($document));

        if (empty($values->raw('agent_token_id')) && empty($values->raw('agent_client_id'))) {
            return '';
        }

        return (\trim($values->string('agent_label')) !== '') ? $values->string('agent_label') : KText::_('AGENT_LABEL_UNNAMED', 'an AI agent');
    }

    /**
     * Who made the document, for the person who looks at it:
     *   their own, by hand                    "You"
     *   their own, through an agent           "You, via Claude"
     *   a colleague's                         "Anna Berger"
     *   a colleague's, through an agent       "Anna Berger, via Claude"
     *   of a colleague who left the company   "Anna Berger, handed over to you" / "..., handed over to Tom Reiter"
     *
     * @param object $document A quote's or an order's row (author_party_id, handed_over_from_party_id and the
     *                         agent columns)
     * @param int $viewerPartyId The person who looks
     * @param string|null $authorName The author's name where the caller has it; read otherwise
     * @return string Plain text: escape it
     */
    #[LegacyName('ConfigboxAgentAccess::getAuthorLine')]
    public function getAuthorLine(object $document, int $viewerPartyId, ?string $authorName = null): string
    {
        $values = new Row(\get_object_vars($document));
        $authorId = $values->int('author_party_id');
        $isOwn = ($authorId === $viewerPartyId);
        $agent = $this->getAgentLabel($document);

        // Made by a colleague who left the company: their name stays, with who has it now
        if (!empty($values->raw('handed_over_from_party_id'))) {
            $makerName = $this->getPartyName($values->int('handed_over_from_party_id'));

            if ($isOwn) {
                return \sprintf(KText::_('COMMERCE2_HANDED_OVER_TO_YOU', '%s, handed over to you'), $makerName);
            }

            return \sprintf(KText::_('COMMERCE2_HANDED_OVER_TO_NAME', '%s, handed over to %s'), $makerName, $authorName ?? $this->getPartyName($authorId));
        }

        if ($isOwn) {
            return ($agent !== '') ? \sprintf(KText::_('AGENT_BY_YOU_VIA', 'You, via %s'), $agent) : KText::_('COMMERCE2_CUSTOMER_BY_YOU', 'You');
        }

        $authorName ??= $this->getPartyName($authorId);

        return ($agent !== '') ? \sprintf(KText::_('AGENT_BY_NAME_VIA', '%s, via %s'), $authorName, $agent) : $authorName;
    }

    protected function getPartyName(int $partyId): string
    {
        return (string) $this->database->getValue('SELECT `display_name` FROM `#__cbx_party` WHERE `id` = :id', ['id' => $partyId]);
    }
}
