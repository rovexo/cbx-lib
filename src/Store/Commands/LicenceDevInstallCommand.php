<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Store\Licence\DevelopmentEntitlement;

/**
 * Gives a development site a licence of its own.
 */
class LicenceDevInstallCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:licence:dev-install', 'Development sites: install a full licence from the local licence mock')
            ->option('addons', 'Comma list of the add-ons to license (portal,ai,bom). Default: all three.')
            ->flag('remove', 'Switch the development entitlement off again (the site then checks with the production licence server).')
            ->needs('settings:manage')
            ->help(<<<'HELP'
The <info>%command.name%</info> command gives a DEVELOPMENT site (localhost, *.local, *.test, *.ddev.site, ...) a signed entitlement with every add-on, complimentary, from the licence mock in the component's build/licence-mock/ (never part of a release). It points the site's licence server at that mock, switches the development mode on (the mock's test key is accepted only then) and runs the first check. From then on the site checks daily against its own mock like a shop would against the licence server.

Run it once per development site and per worktree slot, with the site's host - the entitlement is bound to the address:

  <info>HTTP_HOST=shop.ddev.site %command.full_name%</info>
  <info>HTTP_HOST=shop.ddev.site %command.full_name% --addons=portal,ai</info>
  <info>HTTP_HOST=shop.ddev.site %command.full_name% --remove</info>

Exit codes:
  <info>0</info>  installed (or removed)
  <info>1</info>  not a development host, the mock is missing, or the first check failed
HELP);
    }

    public function __construct(protected DevelopmentEntitlement $entitlement)
    {
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Development licence');

        if ($input->isOn('remove')) {
            $this->entitlement->remove();
            $output->success('The development entitlement is removed. Licensing is not enforced on this site.');

            return self::DONE;
        }

        $result = $this->entitlement->install($this->getMockState($input));

        if (!$result['ok']) {
            $output->error($result['code'] . ': ' . $result['message']);

            return self::FAILED;
        }

        foreach (ConfigboxCliHelper::getLicenceStatus() as $line) {
            $output->text($line);
        }

        $output->success($result['message']);

        return self::DONE;
    }

    /**
     * @return array<string, mixed> Empty for everything the mock has
     */
    protected function getMockState(Input $input): array
    {
        if ($input->getOption('addons') === null) {
            return [];
        }

        $wanted = $input->getWords('addons');
        $state = $this->entitlement->getDefaultMockState();
        $state['addons'] = \array_values(\array_filter($state['addons'], static fn (array $addon): bool => \in_array($addon['id'], $wanted, true)));

        return $state;
    }
}
