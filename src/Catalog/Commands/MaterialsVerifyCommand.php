<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Commands;

use ConfigboxCliHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;

/**
 * Runs the reference configurations of the materials lists and compares the results.
 */
class MaterialsVerifyCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:materials:verify', 'Run the reference configurations of the materials lists and report which still pass')
            ->option('product', 'Only this product (by id). Default: every product that has reference configurations.', placeholder: 'id')
            ->flag('stale-fails', 'Count a stale reference (one naming an answer that no longer exists) as a failure.')
            ->needs('materials:view')
            ->withAddon('bom')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command runs every reference configuration - a saved set of selections with the materials it is supposed to give - against the current materials lists and reports, per reference, whether the result still matches.

A reference that differs names what changed: a part that is new, a part that is gone, a quantity that moved, a group promise that is broken. A stale reference names an answer that no longer exists and is reported but does not fail the run unless --stale-fails is given.

The exit code is non-zero when any reference fails, so a deploy script or a CI job can stop on a materials list that changed what an order would get.

  <info>%command.full_name%</info>                  every product
  <info>%command.full_name% --product=12</info>     one product

Exit codes:
  <info>0</info>  every reference configuration passes (stale ones are only reported), or there is none
  <info>1</info>  a reference gives different materials - or is stale, with --stale-fails; --product is not an id; or a mistyped option or a missing argument
  <info>2</info>  Bill of materials is not part of the CBX licence (one stderr line addon_required: bom)
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Materials Lists: Reference Configurations');

        $report = ConfigboxCliHelper::verifyMaterials($input->getWholeNumber('product', 'a product id'));

        if ($report['references'] === []) {
            $output->warning('No reference configuration to run. Save one from the materials preview in the admin.');

            return self::DONE;
        }

        $rows = [];

        foreach ($report['references'] as $reference) {
            $rows[] = [$reference['productTitle'], $reference['title'], \strtoupper($reference['result']), \implode("\n", $reference['summary'])];
        }

        $output->table(['product' => 'Product', 'reference' => 'Reference', 'result' => 'Result', 'what changed' => 'What changed'], $rows);
        $output->facts(['Passed' => $report['passed'], 'Failed' => $report['failed'], 'Stale' => $report['stale']]);
        $output->newLine();

        $failed = $report['failed'] + ($input->isOn('stale-fails') ? $report['stale'] : 0);

        if ($failed > 0) {
            $output->error($failed . ' reference configuration(s) do not give what they are supposed to.');

            return self::FAILED;
        }

        $output->success('Every reference configuration still passes.');

        return self::DONE;
    }
}
