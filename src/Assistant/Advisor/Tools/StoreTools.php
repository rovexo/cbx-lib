<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Tools;

use ConfigboxCustomToolsHelper;
use Exception;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorSettings;
use Rovexo\CbxCore\Assistant\Advisor\ToolSet\StoreToolDefinitions;
use stdClass;

/**
 * A store's own tool (event `onConfigboxGetCustomTools`) and what its answer may ask of the turn: `openUrl`,
 * `url`, `refreshConfiguration`, `configurationGone`, `error`; an input field `reason` is journalled.
 *
 * A store's tool is not a special case of a built-in one - it is the store's own code, reached after every
 * tool this component ships has had its turn. A refusal is thrown, and the loop around the tools turns that
 * into `{"error": ...}` for the model.
 */
class StoreTools
{
    public function __construct(protected AdvisorSettings $settings, protected StoreToolDefinitions $storeTools)
    {
    }

    /**
     * Whether a store declared a tool of this name.
     */
    public function isStoreTool(string $name): bool
    {
        return (bool) ConfigboxCustomToolsHelper::isCustomTool($name);
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array<array-key, mixed>
     * @throws Exception On a withheld tool, a missing argument, or a callback that failed
     */
    public function run(string $name, array $input, int $cartPositionId, int $productId, ?stdClass $turn, string $surface): array
    {
        $settings = $this->settings->get();

        $result = $this->runStoreTool(
            $name,
            $input,
            $this->storeTools->getContext($surface, $cartPositionId, $productId, Loose::int($turn->conversationId ?? null))
        );

        $url = isset($result['openUrl']) ? \trim(Loose::text($result['openUrl'])) : '';
        // Consumed here; `url` carries the address on into the reply either way.
        unset($result['openUrl']);

        // THE HANDOVER, behind the SAME permission as open_configurator and show_page. A tool's
        // job often ends on a page the conversation cannot show - a quote, an order, an account
        // screen - and taking the visitor there is the natural last step. A store that does not
        // let the assistant move the visitor around does not let it do this either, and then the
        // address is offered as a link instead of being followed.
        $navigating = ($url !== '' && !empty($settings['mayDrivePage']));

        $turn = Collector::need($turn);

        if ($navigating) {
            Collector::add($turn, 'uiCommands', ['command' => 'openUrl', 'url' => $url]);
            $result['note'] = 'That page opens right after your reply arrives, so write the reply as the '
                . 'handover - say what they will find there. Do not also paste the address.';
        } elseif ($url !== '') {
            $result['note'] = 'This store does not let you move the visitor between pages. Give them the '
                . 'address in your reply instead, and say what they will find there.';
        }

        // The journal, in the same shape as every built-in action, so a store's own tool shows up
        // in the turn's event list and the conversation can be read back whole. A tool that
        // declares a `reason` argument has its reason recorded like the driving tools' is.
        $action = [
            'action' => $name,
            'accepted' => empty($result['error']),
            'outcome' => empty($result['error']) ? 'done' : 'refused',
            'reason' => isset($input['reason']) ? \trim(Loose::text($input['reason'])) : '',
        ];

        if (isset($result['url'])) {
            $action['payload'] = ['url' => $result['url']];
        }

        Collector::add($turn, 'actions', $action);

        // A tool that CHANGED the configuration says so, and the panel re-renders it exactly as it
        // does after set_selection. Without this a store's tool could leave the visitor looking at
        // a page that no longer matches what the server holds - the one failure the advisor's own
        // tools go to some length to avoid.
        if (!empty($result['refreshConfiguration'])) {
            $turn->stateChanged = true;
        }

        // THE CONFIGURATION THIS CONVERSATION IS ABOUT IS GONE - a tool that consumed it (moved it
        // onto a quote, turned it into an order) says so, and the panel drops a transcript it can
        // no longer ground, exactly as it does after remove_cart_line. Without this the next
        // message would be answered about a cart position that no longer exists.
        //
        // The CART page also has to re-render, because the line the visitor was looking at has
        // left it - but only when we are not navigating away from that page anyway. The panel
        // does one or the other and a refresh would win the race (it is handled before the
        // navigation is), so a tool that ends in a handover must not also ask for a reload.
        if (!empty($result['configurationGone'])) {
            $turn->positionRemoved = true;
            if (!$navigating) {
                $turn->cartChanged = true;
            }
        }

        unset($result['refreshConfiguration'], $result['configurationGone']);

        return $result;
    }

    /**
     * @param array<array-key, mixed> $input
     * @param array<array-key, mixed> $context
     * @return array<array-key, mixed> The callback's result, normalised
     * @throws Exception
     */
    protected function runStoreTool(string $name, array $input, array $context): array
    {
        return ConfigboxCustomToolsHelper::run($name, $input, $context);
    }
}
