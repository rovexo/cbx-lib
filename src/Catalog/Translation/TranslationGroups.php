<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation;

use KText;

/**
 * The kinds of texts an administrator chooses from when a language is added, in the order they are translated:
 * products first, so that their terms are settled when the questions come.
 *
 * A store adds a group by replacing this class (`CbxCustom\Catalog\Translation\TranslationGroups`) and names it in
 * a property's definition (`'translationGroup' => 'mygroup'`).
 */
class TranslationGroups
{
    public const PRODUCTS = 'products';
    public const QUESTIONS = 'questions';
    public const ANSWERS = 'answers';
    public const LISTS = 'lists';
    public const EMAILS = 'emails';
    public const CHECKOUT = 'checkout';
    /** Fields of the store's own models. A store's own field on a product, question ... is in that one's group */
    public const OWN = 'own';
    /** Made from the translated titles, not by the translator */
    public const ADDRESSES = 'addresses';
    public const LEGAL = 'legal';

    /** For a property's definition: its texts are not to be translated */
    public const NONE = 'none';

    protected const MODELS = [
        'products' => self::PRODUCTS, 'productdetailpanes' => self::PRODUCTS, 'productmedia' => self::PRODUCTS, 'examples' => self::PRODUCTS,
        'pages' => self::QUESTIONS, 'questions' => self::QUESTIONS,
        'answers' => self::ANSWERS,
        'lists' => self::LISTS,
        'notifications' => self::EMAILS,
        'shippers' => self::CHECKOUT, 'shippingmethods' => self::CHECKOUT, 'paymentmethods' => self::CHECKOUT, 'paymentprovider' => self::CHECKOUT,
        'salutations' => self::CHECKOUT, 'customergroups' => self::CHECKOUT, 'currencies' => self::CHECKOUT, 'countries' => self::CHECKOUT,
        'dealstages' => self::CHECKOUT, 'config' => self::CHECKOUT, 'shopdata' => self::CHECKOUT,
    ];

    /** The fields that are not in their model's group. Addresses of the cart and the account pages are words of the settings */
    protected const FIELDS = [
        'products.label' => self::ADDRESSES, 'pages.label' => self::ADDRESSES, 'lists.label' => self::ADDRESSES,
        'products.product_details_url' => self::NONE, 'config.url_segment_cart' => self::NONE, 'config.url_segment_user' => self::NONE,
        'shopdata.tac' => self::LEGAL, 'shopdata.refundpolicy' => self::LEGAL, 'shopdata.privacypolicy' => self::LEGAL,
        'shopdata.withdrawalform' => self::LEGAL, 'shopdata.withdrawal_after' => self::LEGAL, 'shopdata.deliveryinfo' => self::LEGAL,
        'shopdata.accessibilitystatement' => self::LEGAL, 'shopdata.imprint' => self::LEGAL, 'config.agent_consent_note' => self::LEGAL,
    ];

    /**
     * @return array<string, string> Group => its name for the administrator
     */
    public function getAll(): array
    {
        return [
            self::PRODUCTS => KText::_('CBX_TRANSLATE_GROUP_PRODUCTS', 'Products'),
            self::QUESTIONS => KText::_('CBX_TRANSLATE_GROUP_QUESTIONS', 'Pages and questions'),
            self::ANSWERS => KText::_('CBX_TRANSLATE_GROUP_ANSWERS', 'Answers'),
            self::LISTS => KText::_('CBX_TRANSLATE_GROUP_LISTS', 'Product lists'),
            self::EMAILS => KText::_('CBX_TRANSLATE_GROUP_EMAILS', 'E-mails'),
            self::CHECKOUT => KText::_('CBX_TRANSLATE_GROUP_CHECKOUT', 'Checkout'),
            self::OWN => KText::_('CBX_TRANSLATE_GROUP_OWN', 'Your own extensions'),
            self::ADDRESSES => KText::_('CBX_TRANSLATE_GROUP_ADDRESSES', 'Web addresses'),
            self::LEGAL => KText::_('CBX_TRANSLATE_GROUP_LEGAL', 'Legal texts'),
        ];
    }

    /**
     * @return list<string> What is ticked at first: all but the legal texts, which a lawyer should see
     */
    public function getDefault(): array
    {
        return \array_values(\array_diff(\array_keys($this->getAll()), [self::LEGAL]));
    }

    /**
     * @param string $declared What the property's definition says (`translationGroup`), '' for nothing
     */
    public function getOf(string $model, string $property, string $declared = ''): string
    {
        if ($declared === self::NONE || ($declared !== '' && isset($this->getAll()[$declared]))) {
            return $declared;
        }

        return static::FIELDS[$model . '.' . $property] ?? static::MODELS[$model] ?? self::OWN;
    }
}
