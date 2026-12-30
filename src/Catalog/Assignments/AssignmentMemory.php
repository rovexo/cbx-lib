<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Assignments;

use Rovexo\CbxCore\Configurator\Calculations\CalculationAssignments;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Shipping\ShippingZoneAssignments;
use Rovexo\CbxCore\Store\Places\PlaceAssignments;

/**
 * Makes the assignment services forget what they read, all of them at once.
 *
 * The assignment services answer "who belongs to whom" (a question's product, a page's questions, a zone's
 * shipping methods ...) and keep each answer for the request. Whoever changes the catalogue and then asks about it
 * must get the catalogue as it is now. So:
 *
 *  - KenedoModel calls forgetForTable() with its table after every store, copy, delete, publish and reorder;
 *  - code that changed one of the tables with a plain statement calls forget() itself;
 *  - a process that serves several requests calls forget() between them (the MCP server does).
 *
 * ALL of it is dropped, never only the answers that seem to depend on the table. The answers depend on each other
 * through what the request sees: whether a page is published decides which questions its product has, whether a
 * product is published decides whether it has any. "Which answers did this change touch" has no safe answer, and
 * dropping everything costs a few statements at worst, for a memory that lasts one request anyway.
 *
 * Nothing here is kept in the cache, so no cache entry has to go.
 *
 * A store with an assignment service of its own extends this class: it takes its service in a constructor of its
 * own (passing the others on) and adds it in forget() and getSourceTables().
 */
class AssignmentMemory
{
    /** @var list<string>|null What getSourceTables() gave; the services' lists do not change within a request */
    protected ?array $sourceTables = null;

    public function __construct(
        protected PageAssignments $pages,
        protected QuestionAssignments $questions,
        protected AnswerAssignments $answers,
        protected ProductListAssignments $productLists,
        protected CalculationAssignments $calculations,
        protected ShippingZoneAssignments $shippingZones,
        protected PlaceAssignments $places
    ) {
    }

    /**
     * Drops everything the assignment services read so far.
     */
    #[LegacyName('ConfigboxAssignmentsHelper::forget')]
    public function forget(): void
    {
        $this->pages->forget();
        $this->questions->forget();
        $this->answers->forget();
        $this->productLists->forget();
        $this->calculations->forget();
        $this->shippingZones->forget();
        $this->places->forget();
    }

    /**
     * The tables the assignment services read their answers from, each once. Every service names its own next to
     * its statements (getSourceTables()), where the list can be checked against them; a list kept apart would go
     * stale without anybody noticing, and a table missing from it means answers that are no longer true.
     *
     * @return list<string> Names with the `#__` prefix, as a model gives its table
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getSourceTables')]
    public function getSourceTables(): array
    {
        return $this->sourceTables ??= \array_values(\array_unique(\array_merge(
            $this->answers->getSourceTables(),
            $this->questions->getSourceTables(),
            $this->pages->getSourceTables(),
            $this->calculations->getSourceTables(),
            $this->productLists->getSourceTables(),
            $this->shippingZones->getSourceTables(),
            $this->places->getSourceTables()
        )));
    }

    /**
     * Drops everything when the table is one the assignment services read from, and does nothing otherwise:
     * storing a record of another table (a payment method, a customer) costs this one look.
     *
     * @param string $table As a model gives it, with the `#__` prefix: '#__cbx_questions'. The name is
     *                      compared as it is; the same table written with the real prefix is not recognised
     */
    #[LegacyName('ConfigboxAssignmentsHelper::forgetForTable')]
    public function forgetForTable(string $table): void
    {
        if (\in_array($table, $this->getSourceTables(), true)) {
            $this->forget();
        }
    }
}
