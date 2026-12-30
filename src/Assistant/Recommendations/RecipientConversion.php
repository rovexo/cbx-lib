<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use ConfigboxChatOutreachHelper;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * The move from e-mail contacts to accounts (update 3.8.290): before it, each audience had one e-mail address
 * (ai_contact_<audience>_email); since then it has accounts. What the move did is kept for a notice in Settings.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecipientConversion`.
 */
class RecipientConversion
{
    /** System variable: what the move converted and dropped, until it was shown */
    public const NOTICE_VAR = 'recommendation_recipients_conversion_notice';

    public function __construct(
        protected CommerceSettings $settings,
        protected Database $database,
        protected StaffAccounts $accounts,
        protected RecommendationPeople $people,
        protected SystemVariables $systemVariables
    ) {
    }

    /**
     * Makes the contacts of before the audiences' recipients: an address of an account becomes that account,
     * others are dropped (and logged). The software vendor's contact is not converted. Does nothing once
     * recipients exist.
     *
     * @return array{converted: list<string>, dropped: list<string>} The addresses
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::convertContactsToAccounts')]
    public function convert(): array
    {
        $result = ['converted' => [], 'dropped' => []];

        if (trim((string) $this->settings->get(RecommendationPeople::SETTING_RECIPIENTS, '')) !== '') {
            return $result;
        }

        $row = $this->database->getRow('SELECT * FROM `#__cbx_config_ai` LIMIT 1');

        if ($row === null) {
            return $result;
        }

        $config = [];

        foreach ($this->getSettingSuffixes() as $audience => $suffix) {
            if (!\in_array($audience, RecommendationPeople::AUDIENCES, true)) {
                continue;
            }

            $email = trim((string) ($row['ai_contact_' . $suffix . '_email'] ?? ''));

            if ($email === '') {
                continue;
            }

            $userId = $this->accounts->findIdByEmail($email);
            $account = $userId ? Row::of($this->accounts->get($userId)) : null;

            if ($account !== null && !$account->raw('blocked')) {
                $config[$audience] = ['users' => [$account->int('id')]];
                $result['converted'][] = $email;
            } else {
                $result['dropped'][] = $email;
                KLog::log('3.8.290: the recommendation contact "' . $email . '" (' . $audience . ') belongs to no account of this website and was dropped.', 'warning');
            }
        }

        if ($config) {
            $this->people->setRecipients($config);
        }

        if ($result['converted'] || $result['dropped']) {
            $this->systemVariables->set(static::NOTICE_VAR, (string) json_encode($result));
        }

        return $result;
    }

    /**
     * @return array{converted: array<array-key, mixed>, dropped: array<array-key, mixed>} What the move did, for the
     *         notice in Settings; both empty when there is nothing to show
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getConversionNotice')]
    public function getNotice(): array
    {
        $decoded = json_decode((string) $this->systemVariables->get(static::NOTICE_VAR), true);

        return [
            'converted' => (\is_array($decoded) && isset($decoded['converted'])) ? (array) $decoded['converted'] : [],
            'dropped' => (\is_array($decoded) && isset($decoded['dropped'])) ? (array) $decoded['dropped'] : [],
        ];
    }

    /**
     * The notice was shown: it is not shown again.
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::clearConversionNotice')]
    public function clearNotice(): void
    {
        $this->systemVariables->set(static::NOTICE_VAR, '');
    }

    /**
     * @return array<string, string> Audience => the part of its old setting's name (ai_contact_<part>_email)
     */
    protected function getSettingSuffixes(): array
    {
        $suffixes = [];

        foreach (ConfigboxChatOutreachHelper::STAKEHOLDERS as $audience => $definition) {
            $suffixes[(string) $audience] = (string) $definition['settingSuffix'];
        }

        return $suffixes;
    }
}
