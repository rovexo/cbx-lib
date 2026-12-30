<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use KenedoHtml;
use KenedoPlatform;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;
use Rovexo\CbxCore\Sales\Orders\OrderTexts;

/**
 * The store's salutations (#__cbx_salutations: Mr., Ms. ...), the copy a classic order keeps of one, the
 * dropdown an address form picks one with, and the first line of a mail to a person with or without one.
 *
 * A record is the row as the database gives it, with its title in the reader's language. The list is remembered
 * for the request, per language.
 */
class Salutations
{
    /** The type of a salutation's title in #__cbx_strings */
    protected const TITLE_TYPE = 55;

    /** @var array<string, array<array-key, object>> Language tag => the salutations by their id */
    protected array $salutations = [];

    public function __construct(protected RecordTexts $texts, protected OrderTexts $orderTexts)
    {
    }

    /**
     * @return array<array-key, object> The salutations by their id, titles in the reader's language
     */
    #[LegacyName('ConfigboxUserHelper::getSalutations')]
    public function getAll(): array
    {
        $tag = (string) KText::getLanguageTag();

        if (!isset($this->salutations[$tag])) {
            $db = KenedoPlatform::getDb();
            $db->setQuery('SELECT * FROM `#__cbx_salutations`');
            $salutations = $db->loadObjectList('id');

            foreach ($salutations as $id => $salutation) {
                if ($salutation instanceof \stdClass) {
                    $salutation->title = $this->texts->get(self::TITLE_TYPE, $id);
                }
            }

            $this->salutations[$tag] = $salutations;
        }

        return $this->salutations[$tag];
    }

    /**
     * @return object|null The same object for the whole request; null for no id and for one the store does not have
     */
    #[LegacyName('ConfigboxUserHelper::getSalutation')]
    public function get(int $salutationId): ?object
    {
        if ($salutationId === 0) {
            return null;
        }

        return $this->getAll()[$salutationId] ?? null;
    }

    /**
     * The copy of a salutation a classic order keeps, with the title the order keeps.
     *
     * @return object|null Null for no id, no order, and an order that keeps no copy of it
     */
    #[LegacyName('ConfigboxUserHelper::getOrderSalutation')]
    public function getOfOrder(int $salutationId, int $orderId): ?object
    {
        if ($salutationId === 0 || $orderId === 0) {
            return null;
        }

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT * FROM `#__cbx_classic_order_salutations` WHERE `id` = ' . $salutationId . ' AND `order_id` = ' . $orderId);
        $salutation = $db->loadObject();

        if (!$salutation instanceof \stdClass) {
            return null;
        }

        $salutation->title = $this->orderTexts->get($orderId, 'configbox_strings', self::TITLE_TYPE, $salutationId);

        return $salutation;
    }

    /**
     * The dropdown of an address form. Nobody is addressed as the first entry of the list just because they did
     * not look at the field: it starts with "Please choose".
     *
     * @param string $name Name and id of the dropdown
     * @param string|null $selected The id of the chosen salutation; null or '' for none
     * @param string|list<string>|null $cssClasses
     * @param array<string, string> $attributes More HTML attributes of the select (autocomplete, aria-*)
     */
    #[LegacyName('ConfigboxUserHelper::getSalutationDropdown')]
    public function getSelect(string $name, ?string $selected, string|array|null $cssClasses, array $attributes = []): string
    {
        $options = ['' => KText::_('Please choose')];

        foreach ($this->getAll() as $id => $salutation) {
            $options[$id] = (new Row(\get_object_vars($salutation)))->raw('title');
        }

        $select = KenedoHtml::getSelectField($name, $options, $selected, null, false, $cssClasses, null, $attributes);

        return \is_scalar($select) ? (string) $select : '';
    }

    /**
     * The first line of a mail. A person without a salutation is greeted with the name alone: the salutation's
     * placeholder goes with the space next to it, wherever the language puts it.
     *
     * @param string $textKey Key of a text with the placeholders %1$s first name, %2$s last name, %3$s salutation
     * @param string $salutation '' for none
     * @return string Plain text - escape it for HTML
     */
    #[LegacyName('ConfigboxUserHelper::getGreeting')]
    public function getGreeting(string $textKey, string $firstName, string $lastName, string $salutation): string
    {
        $text = (string) KText::_($textKey);

        if (\trim($salutation) === '') {
            $text = (string) \preg_replace('/%3\$s\s|\s?%3\$s/u', '', $text);
        }

        return \sprintf($text, $firstName, $lastName, $salutation);
    }

    /**
     * The next getAll() reads the salutations again.
     */
    public function forget(): void
    {
        $this->salutations = [];
    }
}
