<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * What the addresses under /cbx-api mean, and the few at the root of a website that a standard fixes there
 * (/.well-known/..., /llms.txt). They are the same on every platform: whoever calls them has stored them.
 *
 *     $route = (new EndpointAddresses())->read('cbx-api/v1/products/25');
 *     $request = new Request($route + $_GET, ...);
 *
 * It needs nothing of CBX's start, so a host may ask it in its router. The host takes its own folder and its own word
 * for the language off the path first.
 */
class EndpointAddresses
{
    public const FIRST_WORD = 'cbx-api';

    /**
     * What a machine reads before it connects. The ones without an ending are for hosts that cut it off.
     *
     * @var array<string, array{string, string}> Address => controller, task
     */
    protected const DOCUMENTS = [
        'llms.txt' => ['discovery', 'llmsTxt'],
        'llms' => ['discovery', 'llmsTxt'],
        '.well-known/mcp.json' => ['discovery', 'serverCard'],
        '.well-known/mcp' => ['discovery', 'serverCard'],
        'cbx-api/mcp/server-card' => ['discovery', 'mcpServerCard'],
        '.well-known/ai-catalog.json' => ['discovery', 'aiCatalog'],
        '.well-known/ai-catalog' => ['discovery', 'aiCatalog'],
        '.well-known/ucp' => ['agentcommerce', 'ucpProfile'],
        '.well-known/ucp.json' => ['agentcommerce', 'ucpProfile'],
        '.well-known/acp.json' => ['agentcommerce', 'acpDiscovery'],
        '.well-known/acp' => ['agentcommerce', 'acpDiscovery'],
        '.well-known/oauth-authorization-server' => ['oauth', 'asMetadata'],
        '.well-known/oauth-authorization-server/cbx-api/mcp' => ['oauth', 'asMetadata'],
        '.well-known/oauth-authorization-server/cbx-api/backoffice/mcp' => ['oauth', 'asMetadata'],
        '.well-known/oauth-protected-resource/cbx-api/mcp' => ['oauth', 'prMetadata'],
        '.well-known/oauth-protected-resource/cbx-api/backoffice/mcp' => ['oauth', 'backOfficePrMetadata'],
    ];

    /**
     * Interfaces with addresses of their own. What follows is no controller and task: names from outside never reach a
     * method.
     *
     * @var array<string, array{string, string, bool}> Second word => controller, task, whether it gets the rest of the address
     */
    protected const INTERFACES = [
        'v1' => ['apiv1', 'dispatch', true],
        'mcp' => ['apiv1', 'mcp', false],
        'acp' => ['agentcommerce', 'acp', true],
        'ucp' => ['agentcommerce', 'ucp', true],
    ];

    /**
     * Tasks that others call from outside: another website, a purchasing system, somebody's app. Each is public or
     * checks who calls by itself, so none of them needs a form token of the host's. A task that relies on the
     * visitor's session does not belong here.
     *
     * @var array<string, string> Controller => pattern of its tasks
     */
    protected const CALLED_FROM_OUTSIDE = [
        'backoffice' => 'mcp|metadata|upload',
        'c' => '[A-Za-z0-9]{1,32}',
        'googlesetup' => 'callback',
        'oauth' => '[A-Za-z0-9_]+',
        'punchout' => 'oci|secureOci|cxml|order|start|returnCart',
    ];

    /**
     * @param string $ending What the website puts at the end of its addresses ('.html'), '' for nothing
     */
    public function __construct(protected string $ending = '')
    {
    }

    /**
     * @param string $path Below the website's own address, without the query
     * @return array<string, string>|null What the address means, in the words of CBX: option, controller, task,
     *                                    output_mode, format, and cb_api_path for the rest of the address. null: it is
     *                                    none of these, and the host's to answer
     */
    public function read(string $path): ?array
    {
        $words = \explode('/', \trim($path, '/'));
        $document = static::DOCUMENTS[\implode('/', $words)] ?? null;

        if ($document !== null) {
            return $this->toRoute($document[0], $document[1]);
        }

        // The first word alone names nothing: the host's page for "not found"
        if ($words[0] !== static::FIRST_WORD || ($words[1] ?? '') === '') {
            return null;
        }

        $interface = static::INTERFACES[$words[1]] ?? null;

        if ($interface === null) {
            $words = ($this->ending !== '') ? $this->withoutEnding($words) : $words;

            return $this->toRoute($words[1] ?? '', $words[2] ?? '');
        }

        [$controller, $task, $getsRest] = $interface;

        return $this->toRoute($controller, $task) + ($getsRest ? ['cb_api_path' => $this->getRest($words)] : []);
    }

    /**
     * The same for a host that takes these addresses without checking its own form token (Magento), and has another way
     * for the tasks of its pages: /cbx-api/<controller>/<task> only where the task is called from outside.
     *
     * @return array<string, string>|null null as well for any other task
     */
    public function readCalledFromOutside(string $path): ?array
    {
        $route = $this->read($path);
        $words = \explode('/', \trim($path, '/'));

        if ($route === null || $words[0] !== static::FIRST_WORD || isset(static::INTERFACES[$words[1] ?? ''])) {
            return $route;
        }

        $tasks = static::CALLED_FROM_OUTSIDE[$route['controller']] ?? null;
        $isNamed = $tasks !== null && \count($words) === 3 && \preg_match('#^(?:' . $tasks . ')$#D', $route['task']) === 1;

        return $isNamed ? $route : null;
    }

    /**
     * The addresses at the root of the website, for a host that names its routes before there is a request: every other
     * one there stays the website's own.
     *
     * @return list<string> Without a slash in front: llms.txt, .well-known/mcp.json
     */
    public function getRootDocuments(): array
    {
        return \array_values(\array_filter(
            \array_keys(static::DOCUMENTS),
            static fn (string $path): bool => $path !== 'llms' && !\str_starts_with($path, static::FIRST_WORD . '/')
        ));
    }

    /**
     * Whether an address can be one of these, by its first word alone.
     */
    public function isFirstWord(string $word): bool
    {
        return \in_array($word, [static::FIRST_WORD, '.well-known', 'llms.txt'], true);
    }

    /**
     * @return string The address of a task below the website's own: cbx-api/cart/getCart
     */
    public function write(string $controller, string $task): string
    {
        return static::FIRST_WORD . '/' . \rawurlencode($controller) . '/' . \rawurlencode($task);
    }

    /**
     * @return array<string, string>
     */
    protected function toRoute(string $controller, string $task): array
    {
        return ['option' => 'com_configbox', 'controller' => $controller, 'task' => $task, 'output_mode' => 'view_only', 'format' => 'raw'];
    }

    /**
     * Only the website's own ending goes: /cbx-api/v1/schemas/read/question.json is the name of the schema itself.
     *
     * @param list<string> $words
     */
    protected function getRest(array $words): string
    {
        $rest = \implode('/', \array_slice($words, 2));

        return ($this->ending !== '' && \str_ends_with($rest, $this->ending)) ? \substr($rest, 0, -\strlen($this->ending)) : $rest;
    }

    /**
     * @param non-empty-list<string> $words
     * @return list<string>
     */
    protected function withoutEnding(array $words): array
    {
        $last = \array_pop($words);
        $words[] = ($words !== []) ? (string) \preg_replace('/\.[^.]*$/', '', $last) : $last;

        return $words;
    }
}
