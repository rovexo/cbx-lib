<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use ConfigboxCliHelper;
use Exception;
use Rovexo\CbxCore\Framework\Platform\WholePlatform;
use stdClass;

/**
 * The tool that puts the configuration in hand into the cart: add_to_cart.
 */
class CartEntryTools
{
    public function __construct(protected RuntimeApi $runtimeApi, protected WholePlatform $platform, protected CartAccess $cartAccess)
    {
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     * @throws Exception When the cart's answer cannot be read
     */
    public function addToCart(array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        // A HOST THAT OWNS THE CART (Magento). ConfigBox's cart task finishes the position
        // into ConfigBox's own cart and answers with ConfigBox's cart page - which on Magento
        // is nobody's cart: the quote never heard of it, and the visitor was sent to a page
        // the store does not use. There the configuration reaches the
        // cart the way the summary panel's button does it - the product page's add-to-cart
        // form, which the M2 module turns into a quote item carrying the configuration (and
        // marks the position finished). So: validate here, then have the panel submit that
        // form (the `submitHostCart` UI command); Magento adds the line and shows its cart.
        if ($this->platform->bool('hostOwnsCart')) {
            if (!$this->cartAccess->isOpen($productId)) {
                Collector::add(Collector::need($turn), 'actions', [
                    'action' => 'add_to_cart',
                    'accepted' => false,
                    'outcome' => 'may-not-order',
                    'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
                ]);

                return ['success' => false, 'error' => $this->cartAccess->getRefusal($productId)];
            }

            $missing = $this->runtimeApi->run('getMissingSelectionsProduct', ['cartPositionId' => $cartPositionId]);

            if (\count($missing)) {
                $open = [];
                foreach ($missing as $item) {
                    $title = Loose::at($item, 'title');
                    $text = Loose::at($item, 'text');
                    $id = Loose::at($item, 'id');
                    $open[] = ($title !== null) ? Loose::text($title) : (($text !== null) ? Loose::text($text) : 'question #' . (($id !== null) ? Loose::int($id) : 0));
                }

                Collector::add(Collector::need($turn), 'actions', [
                    'action' => 'add_to_cart',
                    'accepted' => false,
                    'outcome' => 'missing-selections',
                    'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
                ]);

                return [
                    'success' => false,
                    'error' => 'Not added - required questions are still open: ' . \implode('; ', $open) . '. Ask the visitor for those (or set them if they already told you), then add to the cart again.',
                ];
            }

            $turn = Collector::need($turn);
            Collector::add($turn, 'actions', [
                'action' => 'add_to_cart',
                'accepted' => true,
                'outcome' => 'host-cart-submitted',
                'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
            ]);
            $turn->addedToCart = true;
            $turn->redirectUrl = '';
            // `fields` are posted with the form - what makes the host land on its CART rather
            // than back on the product page (Magento: in_cart=1; measured the other way round,
            // the reply promised the cart and the page reloaded the product).
            Collector::add($turn, 'uiCommands', [
                'command' => 'submitHostCart',
                'fields' => (object) $this->platform->array('getHostCartSubmitFields'),
            ]);

            return [
                'success' => true,
                'note' => 'The page is adding the configuration to the shop\'s cart right after your reply and then shows the cart. Write the reply as that hand-over: it is being added now, they will see the cart next, and you are there with them.',
            ];
        }

        // This task predates the API's response document and answers in the older JSON shape. It is run
        // directly and not through RuntimeApi::run(): the response status is left as the task set it.
        $raw = $this->runCartTask($cartPositionId);
        $decoded = \json_decode($raw, true);

        if (!\is_array($decoded)) {
            throw new Exception('Unexpected response from the cart.');
        }

        $succeeded = !empty($decoded['success']);

        $turn = Collector::need($turn);
        Collector::add($turn, 'actions', [
            'action' => 'add_to_cart',
            'accepted' => $succeeded,
            'outcome' => $succeeded ? 'in-cart' : (isset($decoded['feedback']) ? Loose::text($decoded['feedback']) : 'refused'),
            'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
        ]);

        if ($succeeded) {
            $turn->stateChanged = true;
            $turn->addedToCart = true;
            // The older JSON shape flattens custom data onto the response root.
            $turn->redirectUrl = isset($decoded['redirectUrl']) ? Loose::text($decoded['redirectUrl']) : '';

            return ['success' => true, 'note' => 'The configuration is in the cart now.'];
        }

        return [
            'success' => false,
            'error' => $decoded['feedback'] ?? 'Adding to cart failed - most likely required questions are still open.',
        ];
    }

    /**
     * @return string What the task `addConfigurationToCart` printed
     */
    protected function runCartTask(int $cartPositionId): string
    {
        return Loose::text(ConfigboxCliHelper::runTask('configuratorpage', 'addConfigurationToCart', [
            'cartPositionId' => $cartPositionId,
        ]));
    }
}
