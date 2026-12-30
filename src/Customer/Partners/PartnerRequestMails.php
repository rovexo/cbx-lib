<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use Exception;
use KLog;
use KText;
use Rovexo\CbxCore\Access\Website\StaffPage;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Pricing\Currency\CurrencyChoices;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\Recipients\ApprovalMailFooter;
use Rovexo\CbxCore\Sales\Approvals\Recipients\KindRecipients;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientNotifications;
use Rovexo\CbxCore\Sales\Commerce\CommerceMailer;
use Rovexo\CbxCore\Sales\Commerce\MailLinks;

/**
 * The e-mails about a request for a sales partner account:
 *
 *   to the store      when somebody asks: the people who decide these requests get what was said and a link
 *                     to the list of requests
 *   to the applicant  when the request was filed: that it arrived, and that they will hear
 *   to the applicant  when the request is declined: that it was, with what the store wrote
 *
 * The two to the applicant have built-in texts (translated, no setting): they say what happened and nothing a
 * store would want to word differently per campaign.
 *
 * A mail that cannot be sent never fails the thing that triggered it: a request is filed and a decision stands
 * whether or not the mailer worked; the failure is logged.
 */
class PartnerRequestMails
{
    /** What onConfigboxCommerceBeforeMail calls the mails about sales partners ($mail['type']) */
    public const MAIL_TYPE = 'partner';

    public function __construct(
        protected PartnerEmployees $employees,
        protected PartnerApplicationFields $fields,
        protected CurrencyChoices $currencies,
        protected CommerceMailer $mailer,
        protected MailLinks $links,
        protected PartnerArea $area,
        protected KindRecipients $kindRecipients,
        protected RecipientNotifications $notifications,
        protected ApprovalMailFooter $mailFooter,
        protected StaffPage $staffPage
    ) {
    }

    /**
     * @return list<string> The addresses told about a new request. Empty = nobody is told
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::getNotifyAddresses')]
    public function getStoreAddresses(): array
    {
        $addresses = [];

        foreach ($this->getDeciderAddresses() as $address) {
            if (\is_string($address)) {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    /**
     * Tells the people who decide these requests that somebody asked for a sales partner account: one e-mail
     * per person, in their language and time zone.
     *
     * @param int $employeeId The request (#__cbx_company_user)
     * @return int How many were told
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::notifyStoreOfApplication')]
    public function tellStore(int $employeeId): int
    {
        try {
            $employee = $this->employees->get($employeeId);

            if ($employee === null) {
                return 0;
            }

            return $this->tellDeciders(
                fn (object $recipient): bool => $this->mailer->send(
                    self::MAIL_TYPE,
                    self::toText($recipient->email ?? null),
                    $this->getStoreSubject($employee),
                    $this->getStoreText($employee, $recipient)
                )
            );
        } catch (Exception $e) {
            KLog::log('Telling the store about sales partner account request ' . $employeeId . ' failed: ' . $e->getMessage(), 'error');

            return 0;
        }
    }

    /**
     * Tells the applicant that the request arrived. Says nothing about how or when it is decided beyond "we
     * will write": that is the store's, and a promise the software cannot keep for it.
     *
     * @param int $employeeId The request (#__cbx_company_user)
     * @return bool Whether it went out
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::confirmApplicationToApplicant')]
    public function confirmToApplicant(int $employeeId): bool
    {
        return $this->sendToApplicant(
            $employeeId,
            KText::_('COMMERCE2_PARTNER_RECEIVED_SUBJECT', 'Your request for a sales partner account at {shop_name}'),
            KText::_('COMMERCE2_PARTNER_RECEIVED_BODY', "Hello {contact_name},\n\nwe have received your request for a sales partner account for {company}.\n\nWe will look at it and write to you as soon as it is decided. Until then there is nothing you need to do.\n\nYou can see your request here: {request_url}\n\nBest regards\n{shop_name}"),
            'confirmation of the request'
        );
    }

    /**
     * Tells the applicant that the request was declined, with the store's message to them when it wrote one.
     * Their customer account is what it was; the mail says so.
     *
     * @param int $employeeId The request (#__cbx_company_user), already set to rejected
     * @return bool Whether it went out
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::sendDeclineToApplicant')]
    public function tellOfDecline(int $employeeId): bool
    {
        return $this->sendToApplicant(
            $employeeId,
            KText::_('COMMERCE2_PARTNER_DECLINED_SUBJECT', 'About your request for a sales partner account at {shop_name}'),
            KText::_('COMMERCE2_PARTNER_DECLINED_BODY', "Hello {contact_name},\n\nwe have looked at your request for a sales partner account for {company} and cannot approve it.\n\n{message}\n\nYour customer account is not affected by this.\n\nBest regards\n{shop_name}"),
            'decline notice'
        );
    }

    /**
     * @return array<array-key, mixed> The addresses of everybody who decides sales partner requests
     */
    protected function getDeciderAddresses(): array
    {
        return $this->kindRecipients->getAddresses(ApprovalTypes::SALES_PARTNER);
    }

    /**
     * @param object $employee The request as PartnerEmployees gives it
     */
    protected function getStoreSubject(object $employee): string
    {
        return sprintf(
            KText::_('COMMERCE2_PARTNER_NOTIFY_REQUEST_SUBJECT', 'Sales partner account requested: %1$s, %2$s'),
            self::toText($employee->display_name ?? null),
            self::toText($employee->company_name ?? null)
        );
    }

    /**
     * The mail to one of the store's people, in the language that is set for them.
     *
     * @param object $employee The request as PartnerEmployees gives it
     * @param object $recipient Who is told: a record of RecipientRecords
     */
    protected function getStoreText(object $employee, object $recipient): string
    {
        $address = self::toText($employee->email ?? null);
        $info = \is_array($employee->info ?? null) ? $employee->info : [];

        $lines = [
            sprintf(KText::_('COMMERCE2_PARTNER_NOTIFY_REQUEST_INTRO', '%s asks for a sales partner account.'), self::toText($employee->display_name ?? null) . (($address !== '' && $address !== '0') ? ' <' . $address . '>' : '')),
            '',
            KText::_('COMMERCE2_PARTNER_NOTIFY_TOLD', 'What they say about their company:'),
            KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name') . ': ' . self::toText($employee->company_name ?? null),
        ];

        foreach ($this->fields->get(true) as $name => $field) {
            $said = isset($info[$name]) ? trim(self::toText($info[$name])) : '';

            if ($said !== '') {
                $lines[] = $field['label'] . ': ' . (($field['input'] === 'currency') ? $this->currencies->describe($said) : $said);
            }
        }

        $lines[] = '';
        $approvalsUrl = $this->staffPage->getMailUrl($recipient, $this->links->getApprovalsUrl());

        if ($approvalsUrl !== '') {
            $lines[] = KText::_('COMMERCE2_PARTNER_NOTIFY_DECIDE_REQUEST', 'Approve them for one of your sales partners, or decline, here:');
            $lines[] = $approvalsUrl;
        } else {
            $lines[] = KText::_('COMMERCE2_PARTNER_NOTIFY_DECIDE_REQUEST_NO_LINK', 'Approve them for one of your sales partners, or decline, in the back office under Sales partners.');
        }

        $lines[] = '';
        $lines[] = $this->getFooter($recipient);

        return implode("\n", $lines);
    }

    /**
     * One e-mail per person who decides these requests, each written in their language and time zone.
     *
     * @param \Closure(object): bool $send Builds and sends one person's mail; says whether it went out
     * @return int How many went out
     */
    protected function tellDeciders(\Closure $send): int
    {
        return $this->notifications->notify(ApprovalTypes::SALES_PARTNER, $send);
    }

    /**
     * @return string The lines that end a mail to one of the store's people: why they get it, and where to change that
     */
    protected function getFooter(object $recipient): string
    {
        return $this->mailFooter->getFor($recipient);
    }

    /**
     * One e-mail to the person who asked, about their request - before there is a company to speak of.
     *
     * @param string $subject With the placeholders {shop_name}, {company}, {contact_name}
     * @param string $body The same, plus {request_url} and {message} (the store's note to the person)
     * @param string $what What this mail is, for the log
     */
    protected function sendToApplicant(int $employeeId, string $subject, string $body, string $what): bool
    {
        try {
            $employee = $this->employees->get($employeeId);
            $address = ($employee !== null) ? self::toText($employee->email ?? null) : '';

            if ($employee === null || $address === '' || $address === '0') {
                KLog::log('Sales partner account request ' . $employeeId . ' has no e-mail address - no ' . $what . ' was sent.', 'warning');

                return false;
            }

            $companyName = self::toText($employee->company_name ?? null);
            $name = self::toText($employee->display_name ?? null);

            $values = [
                '{shop_name}' => $this->mailer->getStoreName(),
                '{company}' => $companyName,
                '{contact_name}' => (trim($name) !== '') ? $name : $companyName,
                '{request_url}' => $this->links->getStorefrontUrl($this->area->getRequestLink()),
                '{message}' => trim(self::toText($employee->decision_note ?? null)),
            ];

            // A placeholder that stands for nothing leaves no hole in the text
            return $this->mailer->send(self::MAIL_TYPE, $address, strtr($subject, $values), trim((string) preg_replace("/\n{3,}/", "\n\n", strtr($body, $values))));
        } catch (Exception $e) {
            KLog::log('Sending the ' . $what . ' for sales partner account request ' . $employeeId . ' failed: ' . $e->getMessage(), 'error');

            return false;
        }
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
