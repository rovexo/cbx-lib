<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use ConfigboxConfiguratorApiHelper;
use KenedoModel;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Cart\CartActions;

/**
 * The lines of the cart a conversation's position sits in, and whether that cart may still be changed.
 */
class CartLines
{
    public function __construct(protected RuntimeApi $runtimeApi, protected CartActions $cartActions)
    {
    }

    /**
     * Whether the cart this configuration sits in may still be changed.
     *
     * Asked BEFORE the tools are advertised, not after they are called: a cart that has become an
     * order refuses every mutation with a 409, and a tool the model can see is a tool it will
     * eventually offer - so the visitor would be promised a change and then told no. Same question
     * the cart page asks once for its whole template, same answer.
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::cartIsEditable')]
    public function isEditable(int $cartPositionId): bool
    {
        $cartId = $this->getCartId($cartPositionId);

        if ($cartId === null) {
            return false;
        }

        return $this->cartActions->isPermitted('editOrder', $this->getCartDetails($cartId));
    }

    /**
     * The lines of the cart this conversation's position sits in, as the runtime API projects them.
     *
     * Goes through `cart::getCart` with the cart named explicitly rather than reading the model:
     * that task checks the cart belongs to the visitor and applies the price-visibility gates, so a
     * line list assembled here cannot show more than the cart page would.
     *
     * Only FINISHED lines are in a cart, which is the right set for every caller here - an
     * unfinished position is a configuration in progress and is not something the visitor can point
     * at on the cart page.
     *
     * @return array<array-key, mixed> The `positions` of the cart projection, or an empty array
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::getCartLines')]
    public function get(int $cartPositionId): array
    {
        $cartId = $this->getCartId($cartPositionId);

        if ($cartId === null) {
            return [];
        }

        $response = $this->runtimeApi->run('getCart', ['cart_id' => $cartId], 'cart');
        $positions = Loose::at($response, 'data', 'positions');

        return \is_array($positions) ? $positions : [];
    }

    /**
     * Which line a cart tool should act on.
     *
     * THE MODEL MAY NAME A LINE, BUT ONLY ONE OF THIS CART'S. Without a `cart_position_id` the
     * conversation's own line is the target, which is what the panel is grounded in and what every
     * cart tool used to be limited to. With one, it has to be a line of the SAME cart - the cart the
     * visitor is looking at.
     *
     * That is a deliberately tighter rule than ownership. The tasks behind the tools already refuse
     * a position belonging to somebody else (404), so ownership is not what this adds; it stops the
     * assistant reaching into an OLD cart of the same customer, which they are not looking at and
     * did not mention. The id also has to have come from `list_cart_lines` to be known at all, so a
     * guessed number does not resolve.
     *
     * @param array<array-key, mixed> $input          Tool input
     * @param int                     $cartPositionId The conversation's own line
     * @return int The position to act on, or 0 when the named one is not in this cart
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::resolveTargetPosition')]
    public function resolveTarget(array $input, int $cartPositionId): int
    {
        $requested = isset($input['cart_position_id']) ? Loose::int($input['cart_position_id']) : 0;

        if (!$requested || $requested === $cartPositionId) {
            return $cartPositionId;
        }

        foreach ($this->get($cartPositionId) as $line) {
            if (Loose::int(Loose::at($line, 'cartPositionId')) === $requested) {
                return $requested;
            }
        }

        return 0;
    }

    /**
     * The answer a cart tool gives when the model named a line that is not in this cart.
     *
     * @return array{error: string}
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::unknownCartLine')]
    public function unknownLine(int $requested): array
    {
        return [
            'error' => 'Cart line ' . $requested . ' is not in this visitor\'s cart. Call list_cart_lines and '
                . 'use one of the cartPositionId values it returns.',
        ];
    }

    /**
     * @return int|null The cart of a position the visitor may work on; NULL without such a position
     */
    protected function getCartId(int $cartPositionId): ?int
    {
        $position = ConfigboxConfiguratorApiHelper::bindPosition($cartPositionId);

        if (!$position) {
            return null;
        }

        return Loose::int($position->cart_id ?? null);
    }

    /**
     * @return mixed The cart as the cart page reads it
     */
    protected function getCartDetails(int $cartId): mixed
    {
        $model = KenedoModel::getModel('ConfigboxModelCart');

        return \method_exists($model, 'getCartDetails') ? $model->getCartDetails($cartId) : null;
    }
}
