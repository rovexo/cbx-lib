<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Compliance;

use KenedoObject;
use KenedoTimeHelper;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * The log of the legal and tax switches (#__cbx_compliance_log): the disclaimer ticked (action disclaimer), a
 * feature switched off that the rules call required for the store (required_off), every switch change (switch)
 * and the country step of the setup assistant saved (profile). Kept as proof; never pruned.
 *
 * On an install whose update has not made the table yet, nothing is written and nobody has confirmed.
 *
 * A store replaces this class with `CbxCustom\Store\Compliance\ComplianceLog`.
 */
class ComplianceLog
{
    public const ACTION_DISCLAIMER = 'disclaimer';
    public const ACTION_REQUIRED_OFF = 'required_off';
    public const ACTION_SWITCH = 'switch';
    public const ACTION_PROFILE = 'profile';

    public function __construct(
        protected Database $database,
        protected SchemaReader $schema,
        protected BackOfficeAccounts $accounts,
        protected StoreAnswers $storeAnswers
    ) {
    }

    /**
     * Writes one line: what happened, to which feature, in which country the store is, and who was at work.
     *
     * @param string $action One of the ACTION constants
     * @param string $feature '' for none
     * @param string $note '' for none
     */
    #[LegacyName('ConfigboxComplianceRules::log')]
    public function log(string $action, string $feature = '', string $note = ''): void
    {
        if (!$this->schema->hasTable('#__cbx_compliance_log')) {
            return;
        }

        $userId = $this->accounts->getCurrentUserId();
        $account = $userId ? Row::of($this->accounts->getAccount($userId)) : null;

        $this->database->run(
            'INSERT INTO `#__cbx_compliance_log` (`created_at`, `action`, `feature`, `country`, `user_id`, `user_name`, `note`) VALUES (:created, :action, :feature, :country, :userId, :userName, :note)',
            [
                'created' => $this->now(),
                'action' => $action,
                'feature' => ($feature !== '') ? $feature : null,
                'country' => $this->storeAnswers->getCountryCode() ?: null,
                'userId' => $userId ?: null,
                'userName' => ($account !== null && $account->has('name')) ? $account->string('name') : null,
                'note' => ($note !== '') ? $note : null,
            ]
        );
    }

    /**
     * @return KenedoObject|null The confirmation of the disclaimer, the latest line of the log about it: user_id,
     *                           user_name, created_at (UTC) and the line's other columns (id and user_id as
     *                           numbers, the others as texts, null where the line has none) - null while
     *                           nobody ticked it
     */
    #[LegacyName('ConfigboxComplianceRules::getDisclaimerConfirmation')]
    public function getDisclaimerConfirmation(): ?KenedoObject
    {
        if (!$this->schema->hasTable('#__cbx_compliance_log')) {
            return null;
        }

        $row = $this->database->getRow('SELECT * FROM `#__cbx_compliance_log` WHERE `action` = :action ORDER BY `id` DESC LIMIT 1', ['action' => self::ACTION_DISCLAIMER]);

        if (!$row) {
            return null;
        }

        // The line as it always went out: its two numbers as numbers
        foreach (['id', 'user_id'] as $column) {
            if (isset($row[$column])) {
                $row[$column] = (int) $row[$column];
            }
        }

        return new KenedoObject($row);
    }

    /**
     * @return string "Confirmed by T. Huber on Dec 21, 2026" - '' while nobody ticked it. Somebody without a name
     *                is "#" and the account's number
     */
    #[LegacyName('ConfigboxComplianceRules::getDisclaimerConfirmationText')]
    public function getDisclaimerConfirmationText(): string
    {
        $row = Row::of($this->getDisclaimerConfirmation());

        if ($row === null) {
            return '';
        }

        $date = (string) KenedoTimeHelper::getFormatted($row->string('created_at'), 'date');
        $name = $row->string('user_name');

        return \sprintf(KText::_('COMPLIANCE_DISCLAIMER_CONFIRMED', 'Confirmed by %1$s on %2$s'), ($name !== '') ? $name : '#' . $row->int('user_id'), $date);
    }

    /**
     * @return string The moment of a line, in UTC
     */
    protected function now(): string
    {
        return \gmdate('Y-m-d H:i:s');
    }
}
