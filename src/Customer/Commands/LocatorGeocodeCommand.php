<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Commands;

use ConfigboxGeocoder;
use ConfigboxPartnerLocator;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Throwable;

/**
 * Looks up the coordinates of the sales partners for the dealer locator.
 */
class LocatorGeocodeCommand extends Command
{
    /** What became of a partner => how it is said */
    protected const OUTCOMES = [
        'updated' => 'found',
        'unchanged' => 'up to date',
        'manual' => 'entered by hand - kept',
        'not-found' => 'address not found',
        'skipped' => 'no address',
    ];

    public static function describe(): Description
    {
        return Description::of('configbox:locator:geocode', 'Look up the map coordinates of the sales partners for the dealer locator')
            ->flag('force', 'Look up again also where the address did not change. Coordinates entered by hand are still kept.')
            ->needs('customers:manage')
            ->withAddon('portal')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command gives every sales partner its pin on the dealer locator's map: it looks up the coordinates of each partner's address with the service chosen in Settings > Sales partners > Dealer locator (OpenStreetMap or Google), where they are missing or the address changed since the last lookup.

Saving a partner does the same for that partner, and the locator page looks up two missing ones per visit - this command does them all at once, e.g. after an import. OpenStreetMap is asked once a second, as its usage policy wants. Coordinates entered by hand on the company record are never replaced. Expired answers are removed from the lookup cache at the end.

  <info>%command.full_name%</info>           look up what is missing or out of date
  <info>%command.full_name% --force</info>   look up every partner again

Exit codes:
  <info>0</info>  done (also when nothing was to do, or an address was not found)
  <info>1</info>  the locator is switched off or no lookup service is chosen, or the run failed
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Dealer Locator Coordinates');

        if (!ConfigboxPartnerLocator::isSwitchedOn()) {
            $output->error('The dealer locator is switched off (Settings > Sales partners > Dealer locator).');

            return self::FAILED;
        }

        $service = (string) ConfigboxPartnerLocator::getGeocoder();

        if ($service === ConfigboxGeocoder::SERVICE_NONE) {
            $output->error('No lookup service is chosen (Settings > Sales partners > Dealer locator) - enter the coordinates on the company records instead.');

            return self::FAILED;
        }

        $output->text('Service: ' . $service);
        $output->newLine();

        try {
            $counts = ConfigboxPartnerLocator::refreshAllCoordinates($input->isOn('force'), static function (object $partner, string $outcome) use ($output): void {
                $name = \is_scalar($partner->company_name ?? null) ? (string) $partner->company_name : '';
                $output->text($name . \str_repeat(' ', \max(1, 49 - \mb_strlen($name))) . (self::OUTCOMES[$outcome] ?? $outcome));
            });
        } catch (Throwable $e) {
            $output->error('The lookup failed: ' . $e->getMessage());

            return self::FAILED;
        }

        $facts = [];

        foreach (self::OUTCOMES as $outcome => $label) {
            $facts[\ucfirst($label)] = $counts[$outcome] ?? 0;
        }

        $output->newLine();
        $output->facts($facts);
        $output->newLine();
        $output->success('Done.');

        return self::DONE;
    }
}
