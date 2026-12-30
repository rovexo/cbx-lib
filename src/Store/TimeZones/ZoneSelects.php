<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\TimeZones;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Stringable;

/**
 * The "Time zone" selects of the forms. Each method gives the field's HTML; nothing is printed.
 * configbox/timezone.js turns a select into a searchable one (it reads the class `cb-timezone-select` and the
 * `data-cb-timezone` attributes written here).
 */
class ZoneSelects
{
    public function __construct(
        protected ZoneOptions $options,
        protected ZoneNames $names,
        protected ReaderZone $reader,
        protected BrowserZone $browser,
        protected StoreZone $store
    ) {
    }

    /**
     * A searchable "Time zone" select, grouped by region.
     *
     * @param string $name Field name
     * @param string $id Element id
     * @param string $selected Zone to preselect
     * @param bool $allowEmpty Offer "decided by where you are" as an empty first option
     * @param bool $isGuess The preselection is only the store's default: configbox/timezone.js puts the browser's zone in
     * @param string|null $emptyLabel Text of the empty option (default: "Decided by my address")
     * @param array<array-key, mixed> $attributes More HTML attributes of the select (aria-*)
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getSelectHtml')]
    public function getHtml(
        string $name,
        string $id,
        string $selected,
        string $cssClasses = 'form-select',
        bool $allowEmpty = false,
        bool $isGuess = false,
        ?string $emptyLabel = null,
        array $attributes = []
    ): string {
        $attributeText = '';

        foreach ($attributes as $key => $value) {
            $attributeText .= ' ' . \hsc($key) . '="' . \hsc(self::text($value)) . '"';
        }

        $html = '<select name="' . \hsc($name) . '" id="' . \hsc($id) . '" class="' . \hsc($cssClasses) . ' cb-timezone-select" data-always-search="1" data-cb-timezone="1" data-cb-timezone-guess="'
            . ($isGuess ? '1' : '0') . '"' . $attributeText . '>';

        if ($allowEmpty) {
            $html .= '<option value="">' . \hsc($emptyLabel ?? KText::_('TIMEZONE_FROM_ADDRESS', 'Decided by my address')) . '</option>';
        }

        foreach ($this->options->getGrouped() as $group => $zones) {
            $html .= '<optgroup label="' . \hsc($group) . '">';

            foreach ($zones as $zone => $label) {
                $html .= '<option value="' . \hsc($zone) . '"' . (($zone === $selected) ? ' selected="selected"' : '') . '>' . \hsc($label) . '</option>';
            }

            $html .= '</optgroup>';
        }

        return $html . '</select>';
    }

    /**
     * The "Time zone" select for editing an account that exists - in the back office, or the customer's own
     * profile. An account without a zone of its own keeps "Automatic" until somebody picks one: preselecting the
     * zone it resolves to (or the browser's, which in the back office is the member of staff's) would write that
     * zone on every save, a choice nobody made.
     *
     * @param string $current The record's own zone ('': automatic)
     * @param array<array-key, mixed> $attributes More HTML attributes of the select (aria-*)
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getRecordSelectHtml')]
    public function getRecordHtml(string $current, string $name = 'timezone', string $id = 'timezone', string $cssClasses = 'form-select', array $attributes = []): string
    {
        $selected = $this->names->isValid($current) ? $current : '';
        $emptyLabel = (string) KText::_('TIMEZONE_CUSTOMER_AUTOMATIC', 'Automatic - by address, browser or store default');

        return $this->getHtml($name, $id, $selected, $cssClasses, true, false, $emptyLabel, $attributes);
    }

    /**
     * The "Time zone" select of an account form (registration, application, invitation, profile), preselected
     * with what the resolution says for the current visitor - so nobody has to touch it.
     *
     * @param string $current The zone the record has already ('' for a new account)
     * @param array<array-key, mixed> $attributes More HTML attributes of the select (aria-*)
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getAccountSelectHtml')]
    public function getAccountHtml(string $current, string $name = 'timezone', string $id = 'timezone', string $cssClasses = 'form-select', array $attributes = []): string
    {
        $selected = $this->reader->getPreselected($current);
        $isGuess = !$this->names->isValid($current) && $this->browser->getName() === '' && $selected === $this->store->getName();

        return $this->getHtml($name, $id, $selected, $cssClasses, false, $isGuess, null, $attributes);
    }

    /**
     * @return string An attribute's value as text: a list is "Array", as PHP writes it
     */
    protected static function text(mixed $value): string
    {
        if (\is_array($value)) {
            return 'Array';
        }

        return (\is_scalar($value) || $value instanceof Stringable) ? (string) $value : '';
    }
}
