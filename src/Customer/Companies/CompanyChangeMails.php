<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Companies;

use Exception;
use KLog;
use KText;
use Rovexo\CbxCore\Access\Website\StaffPage;
use Rovexo\CbxCore\Customer\Area\CustomerArea;
use Rovexo\CbxCore\Customer\Partners\PartnerArea;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\Recipients\ApprovalMailFooter;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientNotifications;
use Rovexo\CbxCore\Sales\Commerce\CommerceMailer;
use Rovexo\CbxCore\Sales\Commerce\MailLinks;

/**
 * The e-mails about a company's request to change its company details:
 *
 *   to the store    when a company asks: the people who decide these requests get who asks, what (now ->
 *                   asked for), their message, and where to decide
 *   to the company  when the store decided: applied - with what was saved - or declined, with the store's note
 *
 * A mail that cannot be sent never fails the thing that triggered it; the failure is logged.
 */
class CompanyChangeMails
{
    /** What onConfigboxCommerceBeforeMail calls these mails ($mail['type']) */
    public const MAIL_TYPE = 'partner';

    public function __construct(
        protected Database $database,
        protected CompanyChangeFields $fields,
        protected CommerceMailer $mailer,
        protected MailLinks $links,
        protected PartnerArea $partnerArea,
        protected CustomerArea $customerArea,
        protected RecipientNotifications $notifications,
        protected ApprovalMailFooter $mailFooter,
        protected StaffPage $staffPage
    ) {
    }

    /**
     * Tells the people who decide these requests that a company asks for a change of its company details: one
     * e-mail per person, in their language and time zone.
     *
     * @param object|null $request The request as CompanyChangeRequests gives it
     * @param object $company The row of #__cbx_company
     * @return int How many it went out to
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::notifyStoreOfChangeRequest')]
    public function tellStore(?object $request, object $company): int
    {
        try {
            if ($request === null) {
                return 0;
            }

            return $this->tellDeciders(fn (object $recipient): bool => $this->mailer->send(
                self::MAIL_TYPE,
                self::toText($recipient->email ?? null),
                sprintf(KText::_('COMPANY_CHANGE_NOTIFY_SUBJECT', 'Change of company details requested: %s'), self::toText($company->company_name ?? null)),
                $this->getStoreText($request, $company, $recipient)
            ));
        } catch (Exception $e) {
            KLog::log('Telling the store about company change request ' . self::toInt($request->id ?? null) . ' failed: ' . $e->getMessage(), 'error');

            return 0;
        }
    }

    /**
     * Tells the company (whoever asked, else the company's address) what became of their request. A sales
     * partner is pointed to its partner area, a company that buys for itself to its customer area.
     *
     * @param object $request The request as CompanyChangeRequests gives it, decided
     * @param object $company The row of #__cbx_company
     * @return bool Whether it went out
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::notifyPartnerOfChangeDecision')]
    public function tellCompany(object $request, object $company): bool
    {
        try {
            $asked = new Row(get_object_vars($request));
            $record = new Row(get_object_vars($company));

            $person = $this->getContact($asked->int('requested_by_party_id'));
            $to = ($person['email'] !== '') ? $person['email'] : trim($record->string('company_email'));

            if ($to === '') {
                KLog::log('Company change request ' . $asked->int('id') . ' has nobody to tell - no e-mail address.', 'warning');

                return false;
            }

            $storeName = $this->mailer->getStoreName();
            $companyName = $record->string('company_name');
            $applied = ($asked->raw('status') === CompanyChangeRequests::STATUS_APPLIED);

            $lines = [
                sprintf(KText::_('COMPANY_CHANGE_DECIDED_HELLO', 'Hello %s,'), ($person['name'] !== '') ? $person['name'] : $companyName),
                '',
                $applied
                    ? sprintf(KText::_('COMPANY_CHANGE_APPLIED_TEXT', 'we have updated the company details of %s as you asked.'), $companyName)
                    : sprintf(KText::_('COMPANY_CHANGE_DECLINED_TEXT', 'we have looked at your request to change the company details of %s and have not changed them.'), $companyName),
                '',
            ];

            $values = $asked->raw('applied');

            if ($applied && \is_array($values) && $values !== []) {
                $fields = $this->fields->getFor('');

                foreach ($values as $name => $value) {
                    $name = (string) $name;
                    $lines[] = self::labelOf($fields, $name) . ': ' . $this->getShown($name, $value);
                }
                $lines[] = '';
            }

            if (trim($asked->string('decision_note')) !== '') {
                $lines[] = trim($asked->string('decision_note'));
                $lines[] = '';
            }

            if ($record->raw('company_type') === CompanyTypes::DIRECT_CUSTOMER) {
                $lines[] = KText::_('COMPANY_CHANGE_DECIDED_AREA_CUSTOMER', 'Your company details are on the Company tab of your customer area:');
                $lines[] = $this->links->getStorefrontUrl($this->getCustomerAreaLink('company'));
            } else {
                $lines[] = KText::_('COMPANY_CHANGE_DECIDED_AREA', 'Your company details are on the Company tab of your partner area:');
                $lines[] = $this->links->getStorefrontUrl($this->partnerArea->getLink('company'));
            }

            $lines[] = '';
            $lines[] = KText::_('COMPANY_CHANGE_DECIDED_REGARDS', 'Best regards');
            $lines[] = $storeName;

            $subject = sprintf(
                $applied
                    ? KText::_('COMPANY_CHANGE_APPLIED_SUBJECT', 'Your company details at %s were updated')
                    : KText::_('COMPANY_CHANGE_DECLINED_SUBJECT', 'About your requested change of company details at %s'),
                $storeName
            );

            return $this->mailer->send(self::MAIL_TYPE, $to, $subject, implode("\n", $lines));
        } catch (Exception $e) {
            KLog::log('Telling the company about company change request ' . self::toInt($request->id ?? null) . ' failed: ' . $e->getMessage(), 'error');

            return false;
        }
    }

    /**
     * The mail to one of the store's people, in the language that is set for them.
     *
     * @param object $recipient Who is told: a record of RecipientRecords
     */
    protected function getStoreText(object $request, object $company, object $recipient): string
    {
        $asked = new Row(get_object_vars($request));
        $record = new Row(get_object_vars($company));
        $companyName = $record->string('company_name');

        $person = $this->getContact($asked->int('requested_by_party_id'));
        $who = ($person['name'] !== '') ? $person['name'] . (($person['email'] !== '') ? ' <' . $person['email'] . '>' : '') : $companyName;

        $lines = [
            sprintf(KText::_('COMPANY_CHANGE_NOTIFY_INTRO', '%1$s asks to change the company details of %2$s.'), $who, $companyName),
            '',
        ];

        $proposed = $asked->raw('proposed');
        $previous = $asked->raw('previous');
        $previous = \is_array($previous) ? $previous : [];

        if (\is_array($proposed) && $proposed !== []) {
            $lines[] = KText::_('COMPANY_CHANGE_NOTIFY_FIELDS', 'What they want changed (now -> asked for):');
            $fields = $this->fields->getFor('');

            foreach ($proposed as $name => $value) {
                $name = (string) $name;
                $was = isset($previous[$name]) ? $this->fields->getDisplayValue($name, self::toText($previous[$name])) : '';
                $lines[] = self::labelOf($fields, $name) . ': ' . (($was !== '') ? $was : '-') . ' -> ' . $this->getShown($name, $value);
            }
            $lines[] = '';
        }

        if (trim($asked->string('message')) !== '') {
            $lines[] = KText::_('COMPANY_CHANGE_NOTIFY_MESSAGE', 'Their message:');
            $lines[] = trim($asked->string('message'));
            $lines[] = '';
        }

        $url = $this->staffPage->getMailUrl($recipient, $this->links->getBackOfficeUrl('index.php?option=com_configbox&controller=companies&task=edit&id=' . $record->int('id')));

        if ($url !== '') {
            $lines[] = KText::_('COMPANY_CHANGE_NOTIFY_DECIDE', 'Open the company to apply the change - adjusted if need be - or decline it:');
            $lines[] = $url;
        } else {
            $lines[] = ($record->raw('company_type') === CompanyTypes::DIRECT_CUSTOMER)
                ? KText::_('COMPANY_CHANGE_NOTIFY_DECIDE_NO_LINK_COMPANIES', 'Open the company in the back office under Companies to apply the change or decline it.')
                : KText::_('COMPANY_CHANGE_NOTIFY_DECIDE_NO_LINK', 'Open the company in the back office under Sales partners to apply the change or decline it.');
        }

        $lines[] = '';
        $lines[] = $this->getFooter($recipient);

        return implode("\n", $lines);
    }

    /**
     * @return string A field's value as a mail shows it; a dash for none
     */
    protected function getShown(string $name, mixed $value): string
    {
        $value = self::toText($value);

        return (trim($value) !== '') ? $this->fields->getDisplayValue($name, $value) : '-';
    }

    /**
     * @return array{name: string, email: string} The person's name and address ('' when unknown). A person
     *         without an address of their own is reached at the address of their customer record.
     */
    protected function getContact(int $partyId): array
    {
        if ($partyId === 0) {
            return ['name' => '', 'email' => ''];
        }

        $row = $this->database->getRow(
            "SELECT p.`display_name`,
                COALESCE(NULLIF(p.`email`, ''), (SELECT u.`billing_email` FROM `#__cbx_users` AS u WHERE u.`platform_user_id` = p.`platform_user_id` AND u.`is_temporary` = 0 ORDER BY u.`id` LIMIT 1)) AS `email`
            FROM `#__cbx_party` AS p WHERE p.`id` = ?",
            [$partyId]
        );

        return [
            'name' => trim((string) ($row['display_name'] ?? '')),
            'email' => trim((string) ($row['email'] ?? '')),
        ];
    }

    /**
     * One e-mail per person who decides these requests, each written in their language and time zone.
     *
     * @param \Closure(object): bool $send Builds and sends one person's mail; says whether it went out
     * @return int How many went out
     */
    protected function tellDeciders(\Closure $send): int
    {
        return $this->notifications->notify(ApprovalTypes::COMPANY_CHANGE, $send);
    }

    /**
     * @return string The lines that end a mail to one of the store's people: why they get it, and where to change that
     */
    protected function getFooter(object $recipient): string
    {
        return $this->mailFooter->getFor($recipient);
    }

    /**
     * @return string The link of a page of the customer area, before routing
     */
    protected function getCustomerAreaLink(string $tab): string
    {
        return $this->customerArea->getLink($tab);
    }

    /**
     * @param array<array-key, array<array-key, mixed>> $fields Field name => the field
     * @return string The field's label; its name for a field the store no longer has
     */
    protected static function labelOf(array $fields, string $name): string
    {
        return isset($fields[$name]) ? self::toText($fields[$name]['label'] ?? null) : $name;
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    protected static function toInt(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : 0;
    }
}
