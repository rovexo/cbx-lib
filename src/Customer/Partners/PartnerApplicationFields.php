<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use KenedoModel;
use KenedoProperty;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Pricing\Currency\EnabledCurrencies;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Which company data a request for a sales partner account asks for.
 *
 * The fields are the properties of the companies' model (ConfigboxModelCompany) that carry an `applicationField`
 * entry - a customization's own properties included - each with what the store's settings say about it:
 *   required  asked for, and the request is refused without it
 *   optional  asked for
 *   hidden    not asked for
 *
 * A field is: name, label (where it stands alone), formLabel (under its section's heading), section, input
 * (text, email, url, textarea, country, currency), width (columns of 12), mode, default (the mode without a
 * setting) and locked (the store cannot change the mode).
 */
class PartnerApplicationFields
{
    public const MODES = ['required', 'optional', 'hidden'];

    /** The Commerce setting that holds the modes the store chose, as JSON: field name => mode */
    public const SETTING = 'partner_application_fields';

    /** The model whose properties are the fields */
    public const MODEL = 'ConfigboxModelCompany';

    public function __construct(protected CommerceSettings $settings, protected EnabledCurrencies $currencies)
    {
    }

    /**
     * @param bool $onlyAsked true: leave out the hidden ones (what a form shows)
     * @return array<string, array{name: string, label: string, formLabel: string, section: string, input: string, width: int, mode: string, default: string, locked: bool}>
     *         Field name => the field
     */
    #[LegacyName('ConfigboxCommerce2Partner::getApplicationFields')]
    public function get(bool $onlyAsked = true): array
    {
        $chosen = json_decode((string) $this->settings->get(self::SETTING, ''), true);
        $chosen = \is_array($chosen) ? $chosen : [];

        $fields = [];

        foreach ($this->getCompanyProperties() as $name => $property) {
            $definition = $property->getPropertyDefinition('applicationField');

            if (!\is_array($definition)) {
                continue;
            }

            $name = (string) $name;
            $default = isset($definition['default']) ? self::toText($definition['default']) : 'optional';
            $locked = !empty($definition['locked']);
            $mode = (!$locked && isset($chosen[$name]) && \in_array($chosen[$name], self::MODES, true)) ? $chosen[$name] : $default;

            if ($onlyAsked && $mode === 'hidden') {
                continue;
            }

            $label = self::toText($property->getPropertyDefinition('label', $name));

            $fields[$name] = [
                'name' => $name,
                // A field whose label leans on its group's heading in the company form ("First name" under
                // "Contact person") names itself in full where it stands alone
                'label' => isset($definition['settingsLabel']) ? self::toText($definition['settingsLabel']) : $label,
                // What the application form prints above the input, where the section heading already says
                // whose data it is ("Who we talk to" > "First name")
                'formLabel' => isset($definition['formLabel']) ? self::toText($definition['formLabel']) : $label,
                'section' => isset($definition['section']) ? self::toText($definition['section']) : 'company',
                'input' => isset($definition['input']) ? self::toText($definition['input']) : 'text',
                'width' => isset($definition['width']) ? self::toInt($definition['width']) : 12,
                'mode' => $mode,
                'default' => $default,
                'locked' => $locked,
            ];
        }

        return $fields;
    }

    /**
     * Stores which company data the request asks for.
     *
     * @param array<array-key, mixed> $modes Field name => required | optional | hidden (unknown names, other
     *                                       values and locked fields are left out)
     */
    #[LegacyName('ConfigboxCommerce2Partner::setApplicationFieldModes')]
    public function setModes(array $modes): void
    {
        $clean = [];

        foreach ($this->get(false) as $name => $field) {
            if (!$field['locked'] && isset($modes[$name]) && \in_array($modes[$name], self::MODES, true)) {
                $clean[$name] = $modes[$name];
            }
        }

        $this->settings->set(self::SETTING, (string) json_encode($clean));
    }

    /**
     * Changes the modes that are given and differ from what is in effect: a form saved untouched writes nothing.
     *
     * @param array<array-key, mixed> $modes As for setModes(). A field that is not in it stays as it is
     */
    public function change(array $modes): void
    {
        $current = \array_column(\array_filter($this->get(false), static fn (array $field): bool => !$field['locked']), 'mode', 'name');
        $changed = \array_intersect_key($modes, $current) + $current;

        if ($changed != $current) {
            $this->setModes($changed);
        }
    }

    /**
     * @return array<string, string> The form's sections, in order: section => heading
     */
    #[LegacyName('ConfigboxCommerce2Partner::getApplicationSections')]
    public function getSections(): array
    {
        return [
            'company' => KText::_('COMMERCE2_PARTNER_SECTION_COMPANY', 'Your company'),
            'address' => KText::_('COMMERCE2_PARTNER_SECTION_ADDRESS', 'Address'),
            'contact' => KText::_('COMMERCE2_PARTNER_SECTION_CONTACT', 'Who we talk to'),
            'about' => KText::_('COMMERCE2_PARTNER_SECTION_ABOUT', 'About your business'),
        ];
    }

    /**
     * Checks what somebody says about their company against what the store asks for and gives the values to
     * store: trimmed, a country code in capitals, a web address with its scheme, cut to what the columns hold.
     *
     * @param array<array-key, mixed> $input Field name => value (anything else is ignored)
     * @return array<string, string|null> Field name => value, for every field that is asked for; null for none
     * @throws KenedoValidationException naming every field that is missing or wrong
     */
    #[LegacyName('ConfigboxCommerce2Partner::validateApplication')]
    public function validate(array $input): array
    {
        $values = [];
        $problems = [];

        foreach ($this->get(true) as $name => $field) {
            $value = isset($input[$name]) ? trim(self::toText($input[$name])) : '';

            if ($value === '' && $field['mode'] === 'required') {
                $problems[] = ['field' => $name, 'label' => $field['label'], 'message' => sprintf(KText::_('COMMERCE2_PARTNER_FIELD_MISSING', 'Please fill in: %s.'), $field['label'])];
            } elseif ($value !== '' && $field['input'] === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                $problems[] = ['field' => $name, 'label' => $field['label'], 'message' => KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.')];
            } elseif ($value !== '' && $field['input'] === 'currency' && $this->currencies->find((int) $value) === null) {
                $problems[] = ['field' => $name, 'label' => $field['label'], 'message' => sprintf(KText::_('CURRENCY_NOT_ENABLED', 'The currency %s is not one of the store\'s enabled currencies.'), $value)];
            } elseif ($value !== '' && $field['input'] === 'country' && !preg_match('/^[A-Za-z]{2}$/', $value)) {
                $problems[] = ['field' => $name, 'label' => $field['label'], 'message' => KText::_('COMMERCE2_PARTNER_COUNTRY_INVALID', 'The country is a two-letter code, like AT or DE.')];
            }

            if ($field['input'] === 'country') {
                $value = strtoupper($value);
            } elseif ($field['input'] === 'url' && $value !== '' && !preg_match('#^https?://#i', $value)) {
                $value = 'https://' . $value;
            }

            $values[$name] = ($value !== '') ? mb_substr($value, 0, ($field['input'] === 'textarea') ? 5000 : 255) : null;
        }

        if ($problems !== []) {
            throw new KenedoValidationException(implode(' ', array_unique(array_column($problems, 'message'))), $problems);
        }

        return $values;
    }

    /**
     * @return array<array-key, KenedoProperty> The properties of the companies' model, a store's own included
     */
    protected function getCompanyProperties(): array
    {
        return KenedoModel::getModel(static::MODEL)->getProperties();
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
