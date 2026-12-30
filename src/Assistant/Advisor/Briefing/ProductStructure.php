<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Briefing;

use Exception;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Assistant\Advisor\Tools\RuntimeApi;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * One read of a product's structure with the live state of a configuration folded in: the source that the
 * catalog half and the live half of the advisor's briefing are both cut from, and what get_product_details
 * reads a product's questions from.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Briefing\ProductStructure` in
 * `<customization>/src/Assistant/Advisor/Briefing/`.
 */
class ProductStructure
{
    public function __construct(protected RuntimeApi $runtimeApi)
    {
    }

    /**
     * @param int $cartPositionId 0 reads the product without a configuration
     * @return array<array-key, mixed> product, pages[] with their questions and answers
     * @throws Exception When the runtime API refuses the read
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::readStructure')]
    public function read(int $productId, int $cartPositionId): array
    {
        $response = $this->runtimeApi->run('getStructure', [
            'prod_id' => $productId,
            'cartPositionId' => $cartPositionId,
        ]);

        return isset($response['data']) ? LooseValue::items($response['data']) : $response;
    }
}
