<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\ToolSet;

use ConfigboxCustomToolsHelper;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Customer\RequestCustomer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The store's own tools in a surface's set, and the context a store's tool gets.
 *
 * A store registers tools with the event `onConfigboxGetCustomTools` (ConfigboxCustomToolsHelper asks it and
 * checks what comes back); a store tool cannot take the name of a built-in tool of the surface, a clash is
 * dropped. The tools follow the built-in ones, in the order the store gave them: the list is part of what the
 * provider's prompt cache holds.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\ToolSet\StoreToolDefinitions` in
 * `<customization>/src/Assistant/Advisor/ToolSet/`.
 */
class StoreToolDefinitions
{
    public function __construct(protected RequestCustomer $requestCustomer)
    {
    }

    /**
     * What a store's tool is told about the turn, when its definitions are asked for and when it runs.
     *
     * @return array{surface: string, userId: int, productId: int, cartPositionId: int, conversationId: int}
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getCustomToolContext')]
    public function getContext(string $surface, int $cartPositionId = 0, int $productId = 0, int $conversationId = 0): array
    {
        return [
            'surface' => $surface,
            'userId' => $this->requestCustomer->getId(),
            'productId' => $productId,
            'cartPositionId' => $cartPositionId,
            'conversationId' => $conversationId,
        ];
    }

    /**
     * Adds the store's tools to a surface's set.
     *
     * @param array<array-key, mixed> $tools The built-in tools of the surface, each with a `name`
     * @return array<array-key, mixed> The same tools, then the store's
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::appendCustomTools')]
    public function append(array $tools, string $surface, int $cartPositionId = 0, int $productId = 0): array
    {
        $taken = [];

        foreach ($tools as $tool) {
            $taken[] = LooseValue::text(LooseValue::items($tool)['name'] ?? null);
        }

        return \array_merge($tools, $this->getStoreTools($this->getContext($surface, $cartPositionId, $productId), $taken));
    }

    /**
     * @param array<string, mixed> $context
     * @param list<string>         $taken   The names the surface's built-in tools use
     * @return array<array-key, mixed> The store's tool definitions for the model
     */
    protected function getStoreTools(array $context, array $taken): array
    {
        return LooseValue::items(ConfigboxCustomToolsHelper::getAdvisorToolDefinitions($context, $taken));
    }
}
