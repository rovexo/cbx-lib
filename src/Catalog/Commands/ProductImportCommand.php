<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Commands;

use ConfigboxCliHelper;
use ConfigboxProductTransferHelper;
use Rovexo\CbxCore\Framework\Console\Command;
use Rovexo\CbxCore\Framework\Console\Description;
use Rovexo\CbxCore\Framework\Console\Input;
use Rovexo\CbxCore\Framework\Console\Output;
use Rovexo\CbxCore\Framework\Console\WrongInput;
use Rovexo\CbxCore\Framework\Errors\FrameworkException;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Throwable;

/**
 * Reads products from a package, after a check that says what it would do.
 */
class ProductImportCommand extends Command
{
    public static function describe(): Description
    {
        return Description::of('configbox:product:import', 'Import a product transfer package (--dry-run to check it first)')
            ->argument('package', 'The .zip written by configbox:product:export or by the Product Transfer screen.')
            ->option('mode', 'How records get their IDs: "new" adds the products alongside what is here; "exact" replaces the matching products, keeping the package\'s IDs and removing records the package lacks.', 'new')
            ->flag('new-ids', 'In --mode=exact: where an ID the package wants belongs to a DIFFERENT product here, import that item under a new ID instead of overwriting it. Without this such a clash is a blocker.')
            ->flag('force', 'Accept the warnings and proceed without asking. Required for a non-interactive run that raises any.', 'f')
            ->flag('dry-run', 'Run the same check the import runs, report it, and import nothing.')
            ->needs('catalog:manage')
            ->withoutUpdates()
            ->help(<<<'HELP'
The <info>%command.name%</info> command imports a product package written by <info>configbox:product:export</info> or by the Product Transfer screen.

ALWAYS LOOK FIRST. The check is read-only and tells you exactly what the import would do:

  <info>%command.full_name% package.zip --dry-run</info>

Add the products alongside what this install already has — every record gets a new ID:

  <info>%command.full_name% package.zip</info>

Push staging to live — replace the matching products, keeping their IDs, and remove records this site has that the package does not:

  <info>%command.full_name% package.zip --mode=exact</info>

<comment>THE TWO MODES ARE NOT INTERCHANGEABLE.</comment> "new" only ever adds. "exact" overwrites and DELETES, and deleting a question takes any saved cart configuration referring to it with it. Use "exact" when the two installs are meant to end up identical, "new" otherwise.

WARNINGS AND CONFIRMATION. The check grades what it finds:

  <comment>blocker</comment>  the import cannot proceed, and no flag overrides it.
  <comment>warning</comment>  your decision — a CBX version that differs, a tax class this site does not have, cart rows that will be deleted. --force accepts them without a question; without it you are asked interactively, and a non-interactive run refuses.
  <comment>notice</comment>   worth knowing, needs no decision.

So a scripted run that raises warnings and has not said --force <comment>refuses</comment> rather than guessing:

  <info>%command.full_name% package.zip --mode=exact --force</info>

CLASHING IDS. In "exact" mode the package keeps its record IDs — and two installs allocate IDs from the same sequence, so an ID the package wants can already belong to a completely unrelated product here. Overwriting it would silently change THAT product, so it is a blocker. To import anyway, giving just the clashing items new IDs and leaving the other products alone:

  <info>%command.full_name% package.zip --mode=exact --new-ids --force</info>

Everything inside the imported product that refers to a renumbered item is updated to match.

REFERENCES OUT OF THE PACKAGE — tax classes, customer groups, product lists — are matched BY NAME against what this install already has. One that cannot be found is reported and the field is left empty; it is never invented, because a package cannot know this shop's tax rate.

LANGUAGES. The package carries the texts in the source site's languages. A language this site has under another tag is mapped to it: en-US texts land in en-GB (and back), likewise fr-CA/fr-FR, pt-BR/pt-PT. Where the package also carries this site's own tag, that one wins. The check names each mapping (notice) and each language this site has no active language for (warning: those texts are not imported).

Related: <info>configbox:product:export</info> writes a package. The Product Transfer admin screen does the same job with the findings on screen and a tick per warning.

Exit codes:
  <info>0</info>  imported, a --dry-run without blockers, or you answered no at the prompt
  <info>1</info>  no such file, an unknown --mode, a blocker, warnings in a non-interactive run without --force, or the import failed; or a mistyped option or a missing argument
HELP);
    }

    public function run(Input $input, Output $output): int
    {
        $output->title('CBX — Import Products');

        $file = $input->getArgument('package');
        $file = \str_starts_with($file, '/') ? $file : \getcwd() . '/' . $file;
        $mode = $input->getText('mode');
        $withNewIds = $input->isOn('new-ids');

        // Only whether it is there. What is wrong with it otherwise - a folder, an empty or a damaged file - says
        // the class that opens it, with a sentence for each.
        if (!\file_exists($file)) {
            throw new WrongInput('No package at "' . $file . '".');
        }

        if (!ConfigboxCliHelper::isTransferMode($mode)) {
            throw new WrongInput('--mode must be "new" or "exact", got "' . $mode . '".');
        }

        if ($withNewIds && $mode !== 'exact') {
            $output->warning('--new-ids only means anything in --mode=exact, where the package keeps its IDs. Ignoring it.');
            $withNewIds = false;
        }

        try {
            $check = ConfigboxCliHelper::checkProductPackage($file, $mode, $withNewIds);
        } catch (ValidationException $e) {
            $output->error($e->getContextualMessage());

            return self::FAILED;
        } catch (Throwable $e) {
            $output->error('The package could not be read: ' . ($e instanceof FrameworkException ? $e->getContextualMessage() : $e->getMessage()));
            $output->note((string) ConfigboxProductTransferHelper::getLogHint());

            return self::FAILED;
        }

        $output->section(\basename($file) . '  ·  mode: ' . $mode . ($withNewIds ? '  ·  clashing IDs get new ones' : ''));
        $output->lines(ConfigboxCliHelper::describePackageCheck($check, $mode, $withNewIds));

        $warnings = \count($check['warningKinds']);

        if ($input->isOn('dry-run') && $check['canProceed']) {
            $output->note('--dry-run: nothing was imported.'
                . ($warnings > 0 ? ' A real run would need ' . ($input->isInteractive() ? 'your confirmation' : '--force') . '.' : ''));

            return self::DONE;
        }

        return $this->mayImport($input, $output, $check) ?? $this->import($file, $check, $mode, $output);
    }

    /**
     * Warnings are for a person to decide, so no answer means no. --force is the answer of a script, and is not
     * followed by a question: a script without a terminal counts as somebody who is there unless it says otherwise.
     *
     * @param array<string, mixed> $check
     * @return int|null The exit code when nothing is imported
     */
    protected function mayImport(Input $input, Output $output, array $check): ?int
    {
        $isAccepted = $input->isOn('force');
        $warnings = \is_array($check['warningKinds']) ? \count($check['warningKinds']) : 0;
        $isAsked = $check['canProceed'] && $warnings > 0 && !$isAccepted && $input->isInteractive();

        if ($isAsked) {
            $isAccepted = $output->confirm('Proceed despite the ' . $warnings . ' warning(s) above?', false);
        } elseif ($check['canProceed'] && $warnings > 0 && $isAccepted) {
            $output->note('--force: accepting the ' . $warnings . ' warning(s) above.');
        }

        $verdict = ConfigboxCliHelper::mayImportPackage($check, $isAccepted, $isAsked);

        if ($verdict['allowed']) {
            return null;
        }

        if ($isAsked) {
            // Somebody said no. Everything else is a refusal, which a script reads from the exit code.
            $output->note($verdict['reason']);

            return self::DONE;
        }

        $output->error($verdict['reason']);

        return self::FAILED;
    }

    /**
     * @param array{products: array<mixed>, ...} $check
     */
    protected function import(string $file, array $check, string $mode, Output $output): int
    {
        $imported = [];

        try {
            ConfigboxCliHelper::importProductPackage($file, $check, $mode, $imported);
        } catch (Throwable $e) {
            $output->lines(ConfigboxCliHelper::describeTransferFailure($e, $imported, \count($check['products'])));

            return self::FAILED;
        }

        foreach ($imported as $product) {
            $output->text('  imported ' . $product['label'] . ' as product ' . $product['productId']
                . ($product['removedCount'] > 0 ? ' (' . $product['removedCount'] . ' record(s) removed)' : ''));

            // It came without a tax class: it has the store's default one, or there is none
            if ($product['taxNote'] !== '' && $product['hasNoTaxClass']) {
                $output->warning($product['taxNote']);
            } elseif ($product['taxNote'] !== '') {
                $output->text('    ' . $product['taxNote']);
            }
        }

        $output->success(\count($imported) . ' product(s) imported.');

        return self::DONE;
    }
}
