<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Agents\Controllers;

use ConfigboxApiResponse;
use ConfigboxConfiguratorApiHelper;
use ConfigboxRateLimitHelper;
use KLog;
use KRequest;
use Rovexo\CbxCore\Agents\WebMcp\WebMcpAccess;
use Rovexo\CbxCore\Agents\WebMcp\WebMcpRunner;
use Rovexo\CbxCore\Agents\WebMcp\WebMcpTools;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Throwable;

use function get_object_vars;
use function is_array;
use function json_decode;
use function strlen;

/**
 * What the configurator page asks when the assistant in the visitor's browser uses its tools (WebMCP, experimental).
 * The page's script is assets/javascript/webmcp.js.
 *
 * Both tasks are for the visitor's own configuration, in the visitor's own session, and only with the page's form
 * token. An assistant gets nothing here that the visitor could not get by clicking.
 *
 * @see WebMcpRunner
 */
#[LegacyName('ConfigboxControllerWebmcp')]
class WebMcpController extends KenedoController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'webmcp';

    /** The longest input of one call, in bytes */
    protected const MAX_INPUT = 20000;

    /**
     * Both with the form token: what an assistant asks for has to come from the store's own page.
     *
     * @return string[]
     */
    protected function getTaskGuards()
    {
        return [
            'getTools' => KenedoController::GUARD_FORM,
            'callTool' => KenedoController::GUARD_FORM,
        ];
    }

    protected function getDefaultModel()
    {
        return null;
    }
    protected function getDefaultView()
    {
        return null;
    }
    protected function getDefaultViewList()
    {
        return null;
    }
    protected function getDefaultViewForm()
    {
        return null;
    }

    /**
     * For every visitor: whose configuration it is decides each task.
     *
     * @param string $task
     * @return bool
     */
    public function isAuthorized($task = '')
    {
        return true;
    }

    /**
     * The tools for one configuration.
     *
     * Request:  POST cartPositionId
     * Response: 200 {tools: [{name, title, description, inputSchema, effect}]}
     */
    public function getTools(): void
    {

        $position = $this->requirePosition();

        if (!$position) {
            return;
        }

        $tools = [];

        foreach (Cbx::get(WebMcpTools::class)->getOf($position->int('id'), $position->int('prod_id')) as $tool) {
            unset($tool['own']);
            $tools[] = $tool;
        }

        ConfigboxApiResponse::ok(['tools' => $tools])->send();
    }

    /**
     * Runs one tool.
     *
     * Request:  POST cartPositionId, tool, input (JSON object) [, confirmationKey]
     * Response: 200 {answer, page: {refresh, redirectUrl, hostCartFields}} - or, when the visitor has to agree first
     *           and nothing was done, {confirm: {text, key}}
     */
    public function callTool(): void
    {

        $position = $this->requirePosition();

        if (!$position) {
            return;
        }

        $rate = ConfigboxRateLimitHelper::hit('webmcp', 'position:'.$position->int('id'));

        if (!$rate['allowed']) {
            ConfigboxApiResponse::problem(429, 'TOO_MANY_REQUESTS', 'Too many calls in a short time. Wait '.(int) $rate['retryAfter'].' seconds.')->send();
            return;
        }

        $rawInput = KRequest::getString('input', '{}');
        $input = (strlen($rawInput) <= self::MAX_INPUT) ? json_decode($rawInput, true) : null;

        if (!is_array($input)) {
            ConfigboxApiResponse::badRequest('INVALID_INPUT', 'The input is not a JSON object, or it is too long.')->send();
            return;
        }

        try {
            $result = Cbx::get(WebMcpRunner::class)->run(
                KRequest::getString('tool', ''),
                $input,
                $position->int('id'),
                $position->int('prod_id'),
                KRequest::getString('confirmationKey', '')
            );
        } catch (Throwable $e) {
            KLog::logException($e);
            ConfigboxApiResponse::serverError('TOOL_FAILED', 'This did not work. The visitor can do it on the page.')->send();
            return;
        }

        ConfigboxApiResponse::ok($result->toArray())->send();
    }

    /**
     * @return Row|null The visitor's configuration; null when the refusal was sent
     */
    protected function requirePosition(): ?Row
    {

        if (!Cbx::get(WebMcpAccess::class)->isEnabled()) {
            ConfigboxApiResponse::notFound('WEBMCP_OFF', 'Not found.')->send();
            return null;
        }

        $position = ConfigboxConfiguratorApiHelper::getOwnedPosition(KRequest::getInt('cartPositionId', 0));

        if (!$position) {
            ConfigboxApiResponse::notFound('CART_POSITION_NOT_FOUND', KText::_('Cart position does not exist or does not belong to your user account.'))->send();
            return null;
        }

        return new Row(get_object_vars($position));
    }

}
