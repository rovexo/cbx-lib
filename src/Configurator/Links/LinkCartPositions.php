<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

use Exception;
use KenedoModel;

/**
 * The cart positions a link is opened into: the visitor's current one, and a new one beside it.
 *
 * Opening a link never changes a configuration the visitor has. The models from before the namespaces keep the
 * carts and their positions; this class is the one place where the links ask them.
 */
class LinkCartPositions
{
    /**
     * The visitor's configuration of a product: the position the session points at, or a new one where the visitor
     * has no cart yet, or the session's position is finished or of another product.
     *
     * @throws Exception When the visitor's cart cannot be made ready
     */
    public function getCurrentId(int $productId): int
    {
        $page = KenedoModel::getModel('ConfigboxModelConfiguratorpage');
        $positionId = \method_exists($page, 'ensureProperCartEnvironment') ? $page->ensureProperCartEnvironment($productId) : 0;

        return \is_scalar($positionId) ? (int) $positionId : 0;
    }

    /**
     * The visitor's cart, made where the visitor has none yet. Unlike getCurrentId() it looks at no position: a
     * configuration that is started anew never takes over the one the session has, which may be another tab's.
     *
     * @throws Exception When the visitor's cart cannot be made ready
     */
    public function getVisitorsCartId(): int
    {
        $page = KenedoModel::getModel('ConfigboxModelConfiguratorpage');
        $cartId = \method_exists($page, 'ensureCartEnvironment') ? $page->ensureCartEnvironment() : 0;

        return \is_scalar($cartId) ? (int) $cartId : 0;
    }

    /**
     * @return int The cart a position is in; 0 for a position that is not there
     */
    public function getCartId(int $positionId): int
    {
        $positions = KenedoModel::getModel('ConfigboxModelCartposition');
        $position = \method_exists($positions, 'getPosition') ? $positions->getPosition($positionId) : null;
        $cartId = \is_object($position) ? ($position->cart_id ?? null) : null;

        return \is_scalar($cartId) ? (int) $cartId : 0;
    }

    /**
     * Adds a position without selections to a cart. The session points at it from then on.
     *
     * @return int The new position
     * @throws Exception When there is no cart or no product to make it for
     */
    public function create(int $cartId, int $productId): int
    {
        $positions = KenedoModel::getModel('ConfigboxModelCartposition');
        $positionId = \method_exists($positions, 'createEmptyPosition') ? $positions->createEmptyPosition($cartId, $productId) : 0;

        return \is_scalar($positionId) ? (int) $positionId : 0;
    }
}
