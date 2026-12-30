<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Commands;

use ConfigboxApiTokenHelper;
use ConfigboxCliHelper;
use ConfigboxMcpHelper;
use Rovexo\CbxCore\Api\Keys\CommandPermissions;
use Rovexo\CbxCore\Api\Mcp\ToolProcess;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * The MCP server on standard input and output, for an assistant on this machine. In a process that serves for
 * hours a mistake of one tool must not end the others, so each call runs in a process of its own (ToolProcess).
 */
class McpCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:mcp', 'Run the CBX MCP server on stdio for an AI assistant on this machine')
            ->flag('call', 'Internal: run a single tool call read as JSON from stdin, print the JSON result, exit. Used by the server mode to isolate each call in its own process.')
            ->flag('in-process', 'Run tool calls in this process instead of spawning a worker per call. Faster, but only safe while the tool set is read-only. Intended for debugging.')
            ->flag('read-only', 'Withhold everything that changes something, so the assistant only reads. Recommended unless you specifically want it to work for you.')
            ->listOption('scope', 'Narrow what this server may do, as <area>:<level> - catalog:manage, orders:view. Repeat for several. It never does more than the key in CBX_KEY holds.', 's', placeholder: 'scopes')
            ->option('preset', 'A named scope set: author, fulfilment, erp, production, insights, improve, translate, operator, everything. Combines with --scope.', null, 'p')
            ->needs(CommandPermissions::ASKS_ITSELF)
            ->withAddon('ai')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command runs a Model Context Protocol server on stdin/stdout, giving an AI assistant structured access to the CBX catalog: products, configurator pages, questions, answers and product lists.

It speaks newline-delimited JSON-RPC 2.0 and runs until the client closes stdin, which is how MCP clients start and stop a stdio server. You would not normally run it by hand — you register it. It must run under the SITE's PHP (the CBX core is ionCube-encoded and the database host is often only resolvable from inside the application environment), so on a containerised dev site, wrap it:

  <info>claude mcp add cbx -e CBX_KEY=cbx_12_xxx -- %command.full_name%</info>
  <info>claude mcp add cbx -- ddev exec CBX_KEY=cbx_12_xxx %command.full_name% --read-only</info>

(with the full path to the site's console, or started in the site's folder)

<comment>IT NEEDS A KEY OF ITS OWN</comment> in the environment variable <info>CBX_KEY</info>: a personal key or a key of the store, made with <info>cbx:key:create</info> or in the back office. The assistant may do what that key holds. The server key is refused.

Reading:
  <info>cbx_describe_entity</info>  fields, types, required flags and filters for an entity
  <info>cbx_list_entities</info>    list records, with filters and paging
  <info>cbx_get_entity</info>       read one record by id

Writing (omitted entirely with <info>--read-only</info>):
  <info>cbx_create_entity</info>    create a record
  <info>cbx_update_entity</info>    change one — send only the fields you want changed
  <info>cbx_delete_entity</info>    delete one by id

Running the store (each tool with its own permission):
  <info>cbx_describe_install</info>           versions, migrations, charset, languages (system:view)
  <info>cbx_describe_customization</info>     what this store has customized (catalog:view)
  <info>cbx_apply_migrations</info> …         one tool per admin operation, each with its own permission

This is a selection. The server offers more than thirty back-office tools (materials, orders, conversations, product transfer among them); the client's tool list is the full, current set, and the storefront tools a customer's assistant uses are served over <info>POST /cbx-api/mcp</info>, not here.

The tool schemas are GENERATED from each Kenedo model's getPropertyDefinitions(), so they track the models rather than drifting from them. Translatable fields appear once per active language, keyed <comment>field-en-GB</comment>, <comment>field-de-DE</comment>, … because that is what the models read.

Each tool call runs in its own short-lived child process (see the class docblock for why). Pass <info>--in-process</info> to skip that while debugging.

What the assistant may do is what its key holds. <info>--scope</info>, <info>--preset</info> and <info>--read-only</info> narrow it further for this server. <info>cbx:key:permissions</info> prints the permissions. The same key works over <info>POST /cbx-api/mcp</info>.

<comment>The tools that change something change the live store immediately - no staging, no undo.</comment> Use --read-only unless you specifically want the assistant to work for you. An AI that can also run commands on this server is not held back by its key.

Exit codes:
  <info>0</info>  the client closed the connection (the normal end)
  <info>1</info>  an unknown --scope or --preset, or a mistyped option or a missing argument
  <info>2</info>  AI agents, procurement and API is not part of the CBX licence (one stderr line addon_required: ai)
  <info>3</info>  no key in CBX_KEY, or one that does not work
HELP);
    }

    public function __construct(protected ToolProcess $process)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $refusal = ConfigboxCliHelper::getAssistantKeyRefusal();

        if ($refusal !== null) {
            $output->errorLine($refusal);

            return self::KEY_REFUSED;
        }

        $scopes = $this->getScopes($input);

        // The refusal that matters is in the process that does the writing. In the server it only keeps the tools
        // from being offered.
        ConfigboxMcpHelper::setGrantedScopes($scopes);

        if ($input->isOn('call')) {
            return $this->answerOneCall($output);
        }

        return ConfigboxMcpHelper::runStdioLoop(
            $input->isOn('in-process')
                ? ConfigboxMcpHelper::dispatchInProcess()
                : fn (string $name, array $arguments): array => $this->process->call($name, $arguments, $scopes)
        );
    }

    /**
     * The other end of ToolProcess: one call from standard input, one line of JSON as the answer.
     */
    protected function answerOneCall(Output $output): int
    {
        $request = \json_decode((string) \file_get_contents('php://stdin'), true);

        if (!\is_array($request) || !\is_string($request['name'] ?? null)) {
            $output->data($this->toJson(['ok' => false, 'error' => 'Worker got no valid tool call on stdin.']));

            return self::FAILED;
        }

        try {
            $result = ConfigboxMcpHelper::executeTool($request['name'], \is_array($request['arguments'] ?? null) ? $request['arguments'] : []);
            $output->data($this->toJson(['ok' => true, 'result' => $result]));
        } catch (Throwable $e) {
            // A tool that refuses its arguments is an answer, not a failure of the command
            $output->data($this->toJson(['ok' => false, 'error' => $e->getMessage()]));
        }

        return self::DONE;
    }

    /**
     * @return array<string> What the key holds, and of that what the command line leaves
     */
    protected function getScopes(Input $input): array
    {
        $scopes = $input->getWords('scope');
        $preset = $input->getText('preset');

        if ($preset !== '') {
            $scopes = [...ConfigboxApiTokenHelper::expandPreset($preset), ...$scopes];
        }

        if ($scopes !== []) {
            return ConfigboxCliHelper::getAssistantGrant(ConfigboxApiTokenHelper::normaliseScopes($scopes));
        }

        return ConfigboxCliHelper::getAssistantGrant($input->isOn('read-only') ? ConfigboxMcpHelper::getReadGrant() : []);
    }

    protected function toJson(mixed $data): string
    {
        return \json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
