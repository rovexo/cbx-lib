<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use Exception;
use KenedoTimeHelper;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Commerce\CommerceMailer;

/**
 * The welcome e-mail to a sales partner, with the text the store wrote in the settings (PartnerWelcomeTexts).
 *
 * To the person the store just approved: sent automatically when the store switched that on. To the whole
 * company: by hand from the company's record, at any time.
 *
 * A mail that cannot be sent never fails the thing that triggered it: the failure is logged, and the records
 * show that no welcome e-mail went out (`welcome_sent_at` stays empty).
 */
class PartnerWelcomeMails
{
    /** What onConfigboxCommerceBeforeMail calls the mails about sales partners ($mail['type']) */
    public const MAIL_TYPE = 'partner';

    public function __construct(
        protected Database $database,
        protected Partners $partners,
        protected PartnerEmployees $employees,
        protected PartnerPeople $people,
        protected PartnerWelcomeTexts $texts,
        protected CommerceMailer $mailer,
        protected PartnerMemory $memory
    ) {
    }

    /**
     * Sends the welcome e-mail to one person - the one the store just approved. The mail talks to the person
     * and carries what the store wrote to THEM. Notes when it went out on the person's and the company's record.
     *
     * @return list<string> The address it went to. Empty when they have none or no company, or the mailer failed
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::sendWelcomeToEmployee')]
    public function sendToEmployee(int $employeeId): array
    {
        try {
            $employee = $this->employees->get($employeeId);
            $companyId = ($employee !== null) ? self::toInt($employee->company_id ?? null) : 0;
            $partner = ($companyId !== 0) ? $this->partners->get($companyId) : null;
            $address = ($employee !== null) ? self::toText($employee->email ?? null) : '';

            if ($employee === null || $partner === null || $address === '' || $address === '0') {
                KLog::log('Sales partner employee ' . $employeeId . ' has no company or no e-mail address - no welcome e-mail was sent.', 'warning');

                return [];
            }

            [$subject, $body] = $this->texts->getOfLanguage(KText::getLanguageTag());

            $values = $this->texts->getValues($partner);
            $name = self::toText($employee->display_name ?? null);
            $values['{contact_name}'] = (trim($name) !== '') ? $name : $values['{contact_name}'];
            $values['{message}'] = trim(self::toText($employee->decision_note ?? null));

            if (!$this->mailer->send(self::MAIL_TYPE, $address, strtr($subject, $values), $this->texts->fill($body, $values))) {
                return [];
            }

            $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
            $this->database->run('UPDATE `#__cbx_company_user` SET `welcome_sent_at` = :now WHERE `id` = :id', ['now' => $now, 'id' => self::toInt($employee->id ?? null)]);
            $this->database->run('UPDATE `#__cbx_company` SET `welcome_sent_at` = :now WHERE `id` = :id', ['now' => $now, 'id' => self::toInt($partner->id ?? null)]);
            $this->memory->forget();

            return [$address];
        } catch (Exception $e) {
            KLog::log('Sending the welcome e-mail to sales partner employee ' . $employeeId . ' failed: ' . $e->getMessage(), 'error');

            return [];
        }
    }

    /**
     * Sends the welcome e-mail to the whole company (the back office's "send it again"): to each of its people
     * who has an address, and to the company's own address. Notes on the company's record when it went out.
     *
     * @param string|null $subject What the store wrote for this one mail instead of the prepared subject
     * @param string|null $body The same for the text
     * @param array<array-key, string> $cc Addresses that get a copy. The copy travels with the first e-mail, so
     *                                     each of them gets it once; whoever gets the mail anyway gets no copy
     * @return list<string> The addresses it went to. Empty when there was nobody to send it to, or the mailer failed
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::sendWelcome')]
    public function sendToCompany(int $companyId, ?string $subject = null, ?string $body = null, array $cc = []): array
    {
        try {
            $partner = $this->partners->get($companyId);

            if ($partner === null) {
                return [];
            }

            $draft = $this->getDraft($companyId);
            $recipients = $draft['recipients'];

            if ($recipients === []) {
                KLog::log('Sales partner ' . $companyId . ' has no e-mail address - no welcome e-mail was sent.', 'warning');

                return [];
            }

            $subject = (trim((string) $subject) !== '') ? trim((string) $subject) : $draft['subject'];
            $body = (trim((string) $body) !== '') ? trim(str_replace("\r\n", "\n", (string) $body)) : $draft['body'];

            $sentTo = [];

            // Whoever gets the mail anyway needs no copy of it
            $known = array_map('strtolower', $recipients);
            $cc = array_values(array_filter($cc, static fn (string $address): bool => !\in_array(strtolower($address), $known, true)));

            foreach ($recipients as $recipient) {
                if ($this->mailer->send(self::MAIL_TYPE, $recipient, $subject, $body, $cc)) {
                    $sentTo[] = $recipient;
                    $sentTo = array_merge($sentTo, $cc);
                    $cc = [];
                }
            }

            if ($sentTo !== []) {
                $this->database->run(
                    'UPDATE `#__cbx_company` SET `welcome_sent_at` = :now WHERE `id` = :id',
                    ['now' => KenedoTimeHelper::getFormattedOnly('now', 'datetime'), 'id' => self::toInt($partner->id ?? null)]
                );
            }

            return $sentTo;
        } catch (Exception $e) {
            KLog::log('Sending the welcome e-mail to sales partner ' . $companyId . ' failed: ' . $e->getMessage(), 'error');

            return [];
        }
    }

    /**
     * The welcome e-mail as it would go to a company right now: who gets it, and the prepared subject and text
     * with the placeholders filled in. The back office shows it for editing before sending.
     *
     * @return array{recipients: list<string>, subject: string, body: string}
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::getWelcomeDraft')]
    public function getDraft(int $companyId): array
    {
        $partner = $this->partners->get($companyId);

        if ($partner === null) {
            return ['recipients' => [], 'subject' => '', 'body' => ''];
        }

        $recipients = [];

        foreach ($this->people->getOf($companyId) as $person) {
            $address = self::toText($person->email ?? null);
            if ($address !== '' && $address !== '0') {
                $recipients[strtolower($address)] = $address;
            }
        }

        $address = self::toText($partner->company_email ?? null);

        if ($address !== '' && $address !== '0') {
            $recipients[strtolower($address)] = $address;
        }

        [$subject, $body] = $this->texts->getOfLanguage(KText::getLanguageTag());
        $values = $this->texts->getValues($partner);

        return [
            'recipients' => array_values($recipients),
            'subject' => strtr($subject, $values),
            'body' => $this->texts->fill($body, $values),
        ];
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
