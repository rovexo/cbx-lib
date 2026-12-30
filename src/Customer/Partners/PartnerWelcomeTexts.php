<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use Commerce2CommissionService;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceMailer;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;
use Rovexo\CbxCore\Sales\Commerce\MailLinks;

/**
 * The text of the welcome e-mail to a sales partner: what the store wrote in the settings - per language, with
 * placeholders - else the built-in text.
 *
 * Settings (the Commerce settings):
 *   partner_welcome_auto             1|0 - send the welcome e-mail when somebody is approved
 *   partner_welcome_subject_<tag>    per language tag, e.g. partner_welcome_subject_en-GB
 *   partner_welcome_body_<tag>
 */
class PartnerWelcomeTexts
{
    public function __construct(
        protected CommerceSettings $settings,
        protected CommerceMailer $mailer,
        protected MailLinks $links,
        protected PartnerArea $area
    ) {
    }

    /**
     * @return bool Whether approving somebody sends the welcome e-mail by itself (the store's choice; yes
     *              unless it said no)
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::welcomeIsAutomatic')]
    public function isAutomatic(): bool
    {
        return $this->settings->get('partner_welcome_auto', '1') === '1';
    }

    /**
     * @return array<string, string> The placeholders the welcome text may use, with what each one stands for
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::getPlaceholders')]
    public function getPlaceholders(): array
    {
        return [
            '{company}' => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_COMPANY', 'the company\'s name'),
            '{contact_name}' => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_CONTACT', 'the contact person, or the company\'s name when none was given'),
            '{portal_url}' => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_PORTAL', 'the address of the partner area in your shop'),
            '{shop_name}' => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_SHOP', 'your shop\'s name'),
            '{commission}' => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_COMMISSION', 'the company\'s commission percentage'),
            '{message}' => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_MESSAGE', 'your message to the company from its record'),
            '{manager_name}' => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_MANAGER', 'the regional sales manager who looks after the company'),
            '{manager_email}' => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_MANAGER_EMAIL', 'their e-mail address'),
            '{manager_phone}' => KText::_('COMMERCE2_PARTNER_PLACEHOLDER_MANAGER_PHONE', 'their phone number'),
        ];
    }

    #[LegacyName('ConfigboxCommerce2PartnerMail::getDefaultWelcomeSubject')]
    public function getDefaultSubject(): string
    {
        return KText::_('COMMERCE2_PARTNER_WELCOME_DEFAULT_SUBJECT', 'Welcome as a sales partner of {shop_name}');
    }

    #[LegacyName('ConfigboxCommerce2PartnerMail::getDefaultWelcomeBody')]
    public function getDefaultBody(): string
    {
        return KText::_('COMMERCE2_PARTNER_WELCOME_DEFAULT_BODY', "Hello {contact_name},\n\nwe are glad to have {company} as a sales partner.\n\nYour partner area is ready: {portal_url}\nThere you keep your customers, raise quotes and orders for them and see what you earn.\n\n{message}\n\nBest regards\n{shop_name}");
    }

    /**
     * The welcome text in one language - what the store wrote, else the built-in text (in the language of the
     * request).
     *
     * @return array{0: string, 1: string} Subject, text - with the placeholders in them
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::getWelcomeText')]
    public function getOfLanguage(string $languageTag): array
    {
        $subject = trim((string) $this->settings->get('partner_welcome_subject_' . $languageTag, ''));
        $body = trim((string) $this->settings->get('partner_welcome_body_' . $languageTag, ''));

        return [
            ($subject !== '') ? $subject : $this->getDefaultSubject(),
            ($body !== '') ? $body : $this->getDefaultBody(),
        ];
    }

    /**
     * What the placeholders stand for, for one company.
     *
     * @param object $partner A company as Partners::get() gives it
     * @return array<string, string> Placeholder => value
     */
    #[LegacyName('ConfigboxCommerce2PartnerMail::getPlaceholderValues')]
    public function getValues(object $partner): array
    {
        $companyName = self::toText($partner->company_name ?? null);
        $contactName = self::toText($partner->contact_name ?? null);

        return [
            '{company}' => $companyName,
            '{contact_name}' => (trim($contactName) !== '') ? $contactName : $companyName,
            '{portal_url}' => $this->links->getStorefrontUrl($this->area->getLink()),
            '{shop_name}' => $this->mailer->getStoreName(),
            '{commission}' => rtrim(rtrim(number_format($this->getCommissionPercent($partner), 2, '.', ''), '0'), '.') . ' %',
            '{message}' => trim(self::toText($partner->decision_note ?? null)),
            '{manager_name}' => trim(self::toText($partner->manager_name ?? null)),
            '{manager_email}' => trim(self::toText($partner->manager_email ?? null)),
            '{manager_phone}' => trim(self::toText($partner->manager_phone ?? null)),
        ];
    }

    /**
     * Puts the values into a text. A placeholder that stands for nothing leaves no hole in the text.
     *
     * @param array<string, string> $values Placeholder => value
     */
    public function fill(string $text, array $values): string
    {
        return trim((string) preg_replace("/\n{3,}/", "\n\n", strtr($text, $values)));
    }

    /**
     * @return float The commission the company earns, in percent
     */
    protected function getCommissionPercent(object $partner): float
    {
        $rates = Commerce2CommissionService::resolveRates($partner, 0);
        $percent = \is_array($rates) ? ($rates['commissionPercent'] ?? 0) : 0;

        return \is_numeric($percent) ? (float) $percent : 0.0;
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
