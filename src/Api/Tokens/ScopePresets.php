<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Tokens;

use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Presets: a name that stands for a list of permissions when a key is made, and is forgotten then. The key stores
 * the permissions themselves, so a preset can be renamed or retired without touching a key.
 *
 * NO PRESET holds a decision right (`quotes:price`, `customers:approve`, `orders:approve`), personal data
 * (`customers:privacy`), the connections or `code:manage`, not even `everything`: those are ticked by hand.
 */
class ScopePresets
{
    public function __construct(protected TokenScopes $scopes)
    {
    }

    /**
     * @return array<string, array{scopes: list<string>, description: string}> Name => its permissions and what it is for
     */
    #[LegacyName('ConfigboxApiTokenHelper::getPresets')]
    public function getAll(): array
    {
        return [
            'author' => $this->of(['catalog:manage'], KText::_('Building and maintaining the catalog.')),
            'fulfilment' => $this->of(['orders:manage', 'customers:view'], KText::_('Working orders, and seeing who they belong to.')),
            'erp' => $this->of(['quotes:view', 'orders:manage', 'payments:manage', 'customers:manage'], KText::_('KEY_PRESET_ERP', 'Exchanging customers, quotes, orders and payments with the ERP.')),
            'website' => $this->of(['catalog:view'], KText::_('KEY_PRESET_WEBSITE', 'Reading products and prices for a website.')),
            'reading' => $this->of(
                ['catalog:view', 'materials:view', 'quotes:view', 'orders:view', 'payments:view', 'customers:view', 'conversations:view', 'settings:view'],
                KText::_('KEY_PRESET_READING', 'Reading everything the store works with, changing nothing.')
            ),
            'production' => $this->of(['materials:manage', 'orders:view'], KText::_('Feeding the parts catalogue from the ERP and reading the materials of orders.')),
            'insights' => $this->of(['catalog:view', 'conversations:view'], KText::_('Learning from the advisor: what visitors ask, against what the catalog offers.')),
            'improve' => $this->of(['catalog:manage', 'conversations:manage', 'settings:manage'], KText::_('API_TOKEN_PRESET_IMPROVE', 'Working through the recommendations: reading the conversations, changing the catalog and the store settings, and setting recommendations to done.')),
            'translate' => $this->of(['catalog:manage', 'settings:manage'], KText::_('CBX_TRANSLATE_KEY_PRESET', 'Translating the store: products, questions and answers, e-mails and checkout texts, and switching a language on.')),
            'operator' => $this->of(['settings:manage', 'system:manage'], KText::_('Keeping the install healthy: migrations, charset, shipping and tax configuration.')),
            'everything' => $this->of(
                ['catalog:manage', 'materials:manage', 'quotes:manage', 'orders:manage', 'payments:manage', 'customers:manage', 'conversations:manage', 'settings:manage', 'system:manage'],
                KText::_('KEY_PRESET_EVERYTHING', 'Every area but connections and PHP code, and no decisions. For a supervised session.')
            ),
        ];
    }

    /**
     * The presets the back office offers as buttons above a new key. A store changes the list with its own class.
     *
     * @return array<string, string> Name => label
     */
    public function getButtons(): array
    {
        return [
            'erp' => KText::_('KEY_PRESET_ERP_LABEL', 'ERP'),
            'website' => KText::_('KEY_PRESET_WEBSITE_LABEL', 'Website sync'),
            'reading' => KText::_('KEY_PRESET_READING_LABEL', 'Reading only'),
        ];
    }

    /**
     * @param list<string> $scopes
     * @return array{scopes: list<string>, description: string}
     */
    protected function of(array $scopes, string $description): array
    {
        $known = $this->scopes->getKnown();

        return ['scopes' => \array_values(\array_filter($scopes, static fn (string $scope): bool => \in_array($scope, $known, true))), 'description' => $description];
    }

    /**
     * @return list<string> The permissions a preset stands for
     * @throws KenedoValidationException For a name that is no preset; it names the presets there are
     */
    #[LegacyName('ConfigboxApiTokenHelper::expandPreset')]
    public function expand(string $preset): array
    {
        $presets = $this->getAll();
        $preset = \trim($preset);

        if (!isset($presets[$preset])) {
            throw new KenedoValidationException('Unknown preset "' . $preset . '". Known presets are: ' . \implode(', ', \array_keys($presets)) . '.');
        }

        return $presets[$preset]['scopes'];
    }
}
