<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Commands;

use ConfigboxCliHelper;
use ConfigboxTypeGenerator;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Framework\Console\WrongInput;

/**
 * Writes the JSON schemas, the PHP record stubs and the TypeScript types, or checks them.
 */
class GenerateTypesCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:generate-types', 'Regenerate the record classes, JSON schemas and TypeScript types (--check to verify)')
            ->flag('check', 'Verify the committed artifacts match the definitions and exit non-zero if not. Writes nothing.')
            ->flag('schema-drift', 'Report properties whose declared dataType/nullable disagrees with the live table, then exit.')
            ->flag('ignore-customization', 'Build from stock definitions only — no model_property_customization merge, no customization models. What the release packagers use.')
            ->option('output-dir', 'Write the artifacts to this directory instead of the component\'s folder generated/ (for packaging; not combinable with --check).', placeholder: 'dir')
            ->needs('system:view')
            ->withAddon('ai')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command regenerates one typed record class and one JSON schema per entity from the models' property definitions. Both artifacts are produced in a single pass, so they cannot describe different shapes.

  <info>%command.full_name%</info>

Which models take part is decided by <comment>KenedoModel::getEntityName()</comment>: a model that returns a name is generated under that name, and one that returns '' is skipped. Output is deterministic — fields are emitted alphabetically and nothing carries a timestamp — so re-running with no definition change produces no diff.

<comment>ONE ARTIFACT SET, COMMITTED, CUSTOMIZATION BAKED IN.</comment> The command writes to the component's folder <comment>generated/</comment> from the EFFECTIVE definitions: <comment>model_property_customization</comment> merged in, and customization models under <comment>%customization%/models/</comment> included (they opt in like any model, via getEntityName()). Generated artifacts are shipped code: changing what they say is a codebase change. If your customization changes shapes, re-run this command and commit the updated artifacts with it — <info>--check</info> fails until you do. Entities and fields a customization adds are marked with <comment>x-configbox-origin</comment>. Nothing is ever generated into the writable <comment>data/</comment> tree.

<comment>STOCK BUILDS — WHAT A RELEASE SHIPS.</comment> A dev checkout usually has a customization layer installed, and an official release must not carry that install's amendments in its artifacts. <info>--ignore-customization</info> builds from the stock definitions only: no customization merge, no customization models. The release packagers run exactly this, with <info>--output-dir</info> pointing into their staging area, so the package ships a stock set while the checkout's committed set stays untouched:

  <info>%command.full_name% --ignore-customization --output-dir /tmp/stock-generated</info>

With <info>--check</info>, <info>--ignore-customization</info> asks a different question: are the COMMITTED artifacts exactly the stock build — i.e. free of this install's customization? (On a customized install whose committed set follows the doctrine above, that check is EXPECTED to fail; it exists as a release gate.) A customization that shadows stock classes (a model of the same basename, a property type file under <comment>%customization%/properties/</comment>) still takes part even in a stock build — the loaded class IS the definition — so the command lists such classes as a warning instead of pretending they were not there.

<comment>CI DRIFT GATE.</comment> Use <info>--check</info> to verify the committed artifacts still match the definitions. It writes nothing and exits non-zero when a file is missing, stale, or orphaned, so a pipeline can fail a build whose generated code was not regenerated:

  <info>%command.full_name% --check</info>

<comment>FINDING TYPE OVERRIDES.</comment> Property classes carry default column types; a definition only needs an explicit <comment>'dataType'</comment> or <comment>'nullable'</comment> where the default is wrong. <info>--schema-drift</info> compares every column-backed property against the live table and names the ones that disagree, which is the list of definitions worth annotating. It is a diagnostic — the database is never the source of truth and nothing is rewritten:

  <info>%command.full_name% --schema-drift</info>

Generated files are never hand-edited; the next run overwrites them and deletes anything that is no longer generated. Both output directories must be writable by the CLI user.

Exit codes:
  <info>0</info>  generated; with --check everything is current; --schema-drift always (it only reports)
  <info>1</info>  --check found a missing, stale or orphaned file, a directory was not writable, --output-dir was combined with --check, or a mistyped option or a missing argument
  <info>2</info>  AI agents, procurement and API is not part of the CBX licence (one stderr line addon_required: ai)
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $isStockOnly = $input->isOn('ignore-customization');
        $outputDir = $input->getText('output-dir');

        if ($outputDir !== '' && $input->isOn('check')) {
            // A check of another folder would make the exit code mean something else than a pipeline expects
            throw new WrongInput('--output-dir applies to generation only. --check always verifies the committed set.');
        }

        $flavour = $isStockOnly ? ' (stock only)' : '';

        if ($input->isOn('schema-drift')) {
            $output->title('CBX — Property/Schema Drift' . $flavour);
            $output->lines(ConfigboxCliHelper::describeSchemaDrift(ConfigboxCliHelper::reportTypeSchemaDrift($isStockOnly)));

            // It only reports: a mismatch is something to do, not a broken build
            return self::DONE;
        }

        if ($input->isOn('check')) {
            $output->title('CBX — Generated Type Check' . $flavour);
            $drift = ConfigboxCliHelper::checkTypes(ConfigboxTypeGenerator::MODE_BASE, $isStockOnly);
            $output->lines(ConfigboxCliHelper::describeTypeDrift($drift));

            return ($drift !== []) ? self::FAILED : self::DONE;
        }

        $output->title('CBX — Generate Types' . $flavour);
        $output->lines(ConfigboxCliHelper::describeTypeGenerationResult(
            ConfigboxCliHelper::generateTypes(ConfigboxTypeGenerator::MODE_BASE, $isStockOnly, ($outputDir !== '') ? $outputDir : null)
        ));

        return self::DONE;
    }
}
