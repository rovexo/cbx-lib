<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Companies;

use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * A company asks the store to change its company details - and the store decides.
 *
 * Two kinds of company ask: a sales partner (anybody who signs in for it, in the partner area or through their
 * AI agent) and a company that buys for itself (its administrators, in the customer area). Either proposes new
 * values for the company's profile fields or only writes a message. The proposal waits; the company record stays
 * as it is, the companies list marks the company (`change_requested`) and the store's people are told by e-mail.
 *
 * The store then either saves the company's form - with the proposed values, as they are or adjusted; that
 * applies the request - or declines it with a note. The company is told either way.
 *
 * One request per company waits: asking again replaces what waits (and tells the store again). The company may
 * take back what waits.
 */
class CompanyChanges
{
    public function __construct(
        protected Database $database,
        protected Companies $companies,
        protected CompanyChangeFields $fields,
        protected CompanyChangeRequests $requests,
        protected CompanyChangeMails $mails
    ) {
    }

    /**
     * A company asks for a change. Only fields whose value differs from the company's are kept as proposed; a
     * request without such a field needs a message. A request that waits is replaced. The store is told.
     *
     * @param int $companyId The sales partner or the company that buys for itself (#__cbx_company)
     * @param int $partyId Who asks: a person who signs in for the company; 0 for nobody in particular
     * @param array<array-key, mixed> $values Field name => proposed value (fields not sent stay as they are)
     * @param string $message What they want to tell the store
     * @param bool $viaAgent Whether it was asked through an AI agent
     * @return KenedoObject|null The request as CompanyChangeRequests::get() gives it
     * @throws KenedoValidationException For a company that cannot ask, values that are not what the fields
     *                                   want, and a request that changes nothing and says nothing
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::file')]
    public function file(int $companyId, int $partyId, array $values, string $message, bool $viaAgent = false): ?KenedoObject
    {
        $company = $this->companies->get($companyId);
        $type = self::toText($company->company_type ?? null);

        if ($company === null || !$this->fields->isPossibleFor($type) || !$this->requests->isInstalled()) {
            throw new KenedoValidationException(KText::_('COMPANY_CHANGE_NOT_POSSIBLE', 'A change cannot be requested for this company.'));
        }

        $clean = $this->fields->validate($values, $type);
        $current = $this->fields->getCurrentValues($company);
        $proposed = [];
        $previous = [];

        foreach ($clean as $name => $value) {
            if ($value !== $current[$name]) {
                $proposed[$name] = $value;
                $previous[$name] = $current[$name];
            }
        }

        $message = trim($message);

        if (!$proposed && $message === '') {
            $text = KText::_('COMPANY_CHANGE_NOTHING', 'Please change at least one field, or write what should change in the message.');
            throw new KenedoValidationException($text, [['field' => 'change_message', 'label' => 'change_message', 'message' => $text]]);
        }

        $params = [
            'party' => $partyId ?: null,
            'agent' => $viaAgent ? 1 : 0,
            'proposed' => (string) json_encode((object) $proposed, JSON_UNESCAPED_UNICODE),
            'previous' => (string) json_encode((object) $previous, JSON_UNESCAPED_UNICODE),
            'message' => ($message !== '') ? mb_substr($message, 0, 5000) : null,
            'now' => KenedoTimeHelper::getFormattedOnly('now', 'datetime'),
        ];

        $open = $this->requests->getOpen($companyId);

        if ($open !== null) {
            $requestId = self::idOf($open);
            $this->database->run(
                'UPDATE `' . CompanyChangeRequests::TABLE . '` SET `requested_by_party_id` = :party, `via_agent` = :agent, `proposed_values` = :proposed, `previous_values` = :previous, `message` = :message, `requested_at` = :now, `updated_at` = :now WHERE `id` = :id',
                $params + ['id' => $requestId]
            );
        } else {
            $requestId = $this->database->insert(
                'INSERT INTO `' . CompanyChangeRequests::TABLE . "` (`company_id`, `requested_by_party_id`, `via_agent`, `status`, `proposed_values`, `previous_values`, `message`, `requested_at`, `created_at`, `updated_at`)
                VALUES (:company, :party, :agent, 'pending', :proposed, :previous, :message, :now, :now, :now)",
                $params + ['company' => $companyId]
            );
        }

        $this->setFlag($companyId, true);

        $request = $this->requests->get($requestId);

        $this->tellStore($request, $company);

        return $request;
    }

    /**
     * The company takes back what waits.
     *
     * @return KenedoObject|null The request, withdrawn
     * @throws KenedoValidationException When nothing waits
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::withdraw')]
    public function withdraw(int $companyId): ?KenedoObject
    {
        $open = $this->requests->getOpen($companyId);

        if ($open === null) {
            throw new KenedoValidationException(KText::_('COMPANY_CHANGE_NONE_OPEN', 'There is no change request waiting.'));
        }

        $this->close($open, CompanyChangeRequests::STATUS_WITHDRAWN, [], '', 0);

        return $this->requests->get(self::idOf($open));
    }

    /**
     * The store saved the company's form with the request in it: the request is applied. What was saved (which
     * may differ from what was proposed) is kept with it, and the company is told.
     *
     * @param int $staffUserId The website account of who saved; 0 for nobody in particular
     * @return KenedoObject|null The request, applied; null when none waited
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::markApplied')]
    public function markApplied(int $companyId, int $staffUserId): ?KenedoObject
    {
        $open = $this->requests->getOpen($companyId);
        $company = $this->companies->get($companyId);

        if ($open === null || $company === null) {
            return null;
        }

        $now = $this->fields->getCurrentValues($company);
        $applied = [];

        foreach (array_keys(\is_array($open->proposed ?? null) ? $open->proposed : []) as $name) {
            $applied[$name] = $now[$name] ?? '';
        }

        $this->close($open, CompanyChangeRequests::STATUS_APPLIED, $applied, '', $staffUserId);

        $request = $this->requests->get(self::idOf($open));
        $this->tellCompany($request, $company);

        return $request;
    }

    /**
     * The store declines: the company record stays as it is, the company gets the note.
     *
     * @param int $staffUserId The website account of who declined; 0 for nobody in particular
     * @return KenedoObject|null The request, declined
     * @throws KenedoValidationException When nothing waits
     */
    #[LegacyName('ConfigboxCommerce2CompanyChange::decline')]
    public function decline(int $companyId, string $note, int $staffUserId): ?KenedoObject
    {
        $open = $this->requests->getOpen($companyId);
        $company = $this->companies->get($companyId);

        if ($open === null || $company === null) {
            throw new KenedoValidationException(KText::_('COMPANY_CHANGE_NONE_OPEN', 'There is no change request waiting.'));
        }

        $this->close($open, CompanyChangeRequests::STATUS_DECLINED, [], trim($note), $staffUserId);

        $request = $this->requests->get(self::idOf($open));
        $this->tellCompany($request, $company);

        return $request;
    }

    /**
     * Ends a request that waits: with its new status, what was applied, the store's note and who decided. Takes
     * the mark off the company and writes a line to the log.
     *
     * @param array<array-key, string> $applied Field name => the value the company has now
     */
    protected function close(object $request, string $status, array $applied, string $note, int $staffUserId): void
    {
        $record = new Row(get_object_vars($request));

        $this->database->run(
            'UPDATE `' . CompanyChangeRequests::TABLE . "` SET `status` = :status, `applied_values` = :applied, `decision_note` = :note, `decided_at` = :now, `decided_by_user_id` = :user, `updated_at` = :now WHERE `id` = :id AND `status` = 'pending'",
            [
                'status' => $status,
                'applied' => $applied ? (string) json_encode((object) $applied, JSON_UNESCAPED_UNICODE) : null,
                'note' => ($note !== '') ? mb_substr($note, 0, 5000) : null,
                'now' => KenedoTimeHelper::getFormattedOnly('now', 'datetime'),
                'user' => $staffUserId ?: null,
                'id' => $record->int('id'),
            ]
        );

        $this->setFlag($record->int('company_id'), false);

        KLog::log('Company change request ' . $record->int('id') . ' of company ' . $record->int('company_id') . ': ' . $status . ($staffUserId ? ' by back-office user ' . $staffUserId : '') . '.', 'info');
    }

    /**
     * Keeps the companies list's mark in step: whether a request of the company waits.
     */
    protected function setFlag(int $companyId, bool $open): void
    {
        $this->database->run('UPDATE `#__cbx_company` SET `change_requested` = :open WHERE `id` = :id', ['open' => $open ? 1 : 0, 'id' => $companyId]);
    }

    /**
     * Tells the people the store named for these requests that one waits (by e-mail).
     */
    protected function tellStore(?object $request, object $company): void
    {
        if ($request !== null) {
            $this->mails->tellStore($request, $company);
        }
    }

    /**
     * Tells who asked (else the company's address) what became of the request (by e-mail).
     */
    protected function tellCompany(?object $request, object $company): void
    {
        if ($request !== null) {
            $this->mails->tellCompany($request, $company);
        }
    }

    protected static function idOf(object $request): int
    {
        return (new Row(get_object_vars($request)))->int('id');
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
