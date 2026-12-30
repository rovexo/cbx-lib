<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Api\Keys\CommandPermissions;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Runs a controller's task as a request would.
 */
class RunTaskCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:run-task', 'Run a CBX controller task from the CLI, as the /cbx-api/ endpoint runs it')
            ->argument('controller', 'CBX controller name (e.g. cart, configuratorpage).')
            ->optionalArgument('task', 'Controller task to run (a public controller method).', 'display')
            ->moreArguments('param', 'Request parameters as key=value pairs (the GET/POST equivalents), space-separated.')
            ->option('user', 'Run as this user (CBX behaves as if logged in). Accepts an e-mail, a CBX user id, or platform:<host-user-id>. Omit to run as a guest.', null, 'u', placeholder: 'selector')
            ->option('output-mode', 'Output mode: view_only (component output only, the default), in_html_doc, or in_platform_output.', 'view_only', placeholder: 'mode')
            ->needs(CommandPermissions::ASKS_ITSELF)
            ->help(<<<'HELP'
The <info>%command.name%</info> command runs a CBX controller task from the command line exactly as the <comment>/cbx-api/</comment> endpoint runs it over HTTP. The task's output is captured and printed; by default only the component's own output is produced (output_mode=view_only, no page chrome).

Positional arguments:
  <info>controller</info>  the Kenedo controller name (required)
  <info>task</info>        the task / public controller method (default: display)
  <info>param...</info>    any number of key=value request parameters (GET/POST equivalents)

Examples:

  # Run the "display" task of the cart controller as a guest
  <info>%command.full_name% cart</info>

  # Run a specific task with parameters, as a particular user (by e-mail)
  <info>%command.full_name% configuratorpage makeselection questionId=112 selection=3 pageId=29 --user=customer@example.com</info>

  # Run as a CBX user id, or as a user id of the website system
  <info>%command.full_name% cart display --user=42</info>
  <info>%command.full_name% cart display --user=platform:815</info>

Because tasks that expect POST data read it from the request the same way, values you pass are visible to the task via CBX's KRequest regardless of GET/POST — there is no separate flag for method.

Admin controllers (<comment>admin*</comment>) are reachable too, with the permissions of the key in <comment>CBX_KEY</comment> or, without one, of the server key. <info>--user</info> is unrelated to that — it names the acting customer (whose cart and orders the task sees), never an admin identity.

Joomla's console has no web address of its own. Pass the global <info>--live-site=https://www.example.com</info> (or set a real <comment>$live_site</comment> in configuration.php) when the task's output carries links or asset URLs - without it they point at a placeholder host.

Exit codes:
  <info>0</info>  the task ran; its output is printed
  <info>1</info>  a parameter is not key=value, --user names nobody, or the task failed (also an unknown controller or task); or a mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $parameters = ConfigboxCliHelper::parseKeyValueParams($input->getArguments('param'));
        $user = $input->getText('user');

        try {
            $userId = ($user !== '') ? ConfigboxCliHelper::resolveUserId($user) : null;
        } catch (Throwable $e) {
            $output->error('Could not resolve --user: ' . $e->getMessage());

            return self::FAILED;
        }

        try {
            $answer = ConfigboxCliHelper::runTask($input->getArgument('controller'), $input->getArgument('task'), $parameters, $userId, $input->getText('output-mode'));
        } catch (Throwable $e) {
            $output->error('Task failed: ' . $e->getMessage());

            return self::FAILED;
        }

        $output->data($answer);

        return self::DONE;
    }
}
