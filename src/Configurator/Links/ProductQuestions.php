<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

use ConfigboxQuestion;
use Rovexo\CbxCore\Catalog\Assignments\QuestionAssignments;

/**
 * The questions of a product, as the links ask for them: which there are, one of them, and the page it is on.
 *
 * The one place where the links ask the catalogue: its question assignments (a service) and the question class
 * from before the namespaces. The other services of the links take this class, so that a host or a test hands
 * them questions of its own, and so that the question class has one place to be replaced in once it is a service.
 */
class ProductQuestions
{
    public function __construct(protected QuestionAssignments $assignments)
    {
    }

    /**
     * @return array<int, int> Question id => question id, in the catalogue's order; empty for a product without
     *                         questions and for one that is not there
     */
    public function getIdsOfProduct(int $productId): array
    {
        return $this->assignments->getIdsOfProduct($productId);
    }

    /**
     * @return ConfigboxQuestion The question as its type's class
     * @throws \Exception For a question that is not there
     */
    public function get(int $questionId): ConfigboxQuestion
    {
        return ConfigboxQuestion::getQuestion($questionId);
    }

    /**
     * @return int The configurator page a question is on; 0 where it is on none
     */
    public function getPageId(int $questionId): int
    {
        return $this->assignments->getPageId($questionId) ?? 0;
    }
}
