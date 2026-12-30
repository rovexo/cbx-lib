<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KenedoObserver;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Every step the assistant knows, in order, and the phases they are grouped in: the shipped definitions, the steps
 * that are classes of their own (shipped and a store's), and what a store's observer makes of both
 * (onConfigboxGetSetupSteps). Worked out once in a request.
 *
 * Which of them this store goes through is StoreSteps'.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\StepList`.
 */
class StepList
{
    /** What a step has when its definition does not say it */
    protected const DEFAULTS = [
        'type' => 'fields', 'phase' => 'store', 'position' => 1000, 'required' => false, 'since' => '', 'class' => '',
        'features' => [SetupFeatures::EVERY_STORE], 'title' => null, 'intro' => '', 'introMore' => '', 'nextLabel' => '',
        'available' => true, 'links' => [], 'fields' => [], 'fieldsFor' => [], 'neededFields' => [], 'sections' => [],
        'roles' => [], 'rolesFor' => [], 'task' => '', 'taskLabel' => '', 'about' => '', 'skip' => '', 'terms' => [], 'help' => '', 'news' => '',
        'compliance' => [], 'part' => '', 'partsAfter' => [], 'partsBefore' => [], 'partsUnder' => [], 'partsEnd' => [], 'skipLabel' => '', 'laterLabel' => '', 'laterLabelRefused' => '', 'continueOnly' => false,
        'fieldLabels' => [], 'fieldHelps' => [], 'fieldWidths' => [], 'fieldChoices' => [], 'fieldSwitches' => [], 'fieldsInPart' => [], 'columns' => 1,
        'model' => 'ConfigboxModelConfig', 'recordId' => 1,
    ];

    /** @var array<string, array<string, mixed>>|null The steps of this request, null before they were asked for */
    protected ?array $steps = null;

    /** @var array<array-key, mixed>|null The phases of this request */
    protected ?array $phases = null;

    public function __construct(
        protected ShippedSteps $shippedSteps,
        protected StepClasses $stepClasses,
        protected StepGuides $stepGuides,
        protected SetupPhases $setupPhases,
        protected StepKeys $stepKeys
    ) {
    }

    /**
     * Every step the assistant knows, in order - whatever the store chose. Each is one decision.
     *
     * A step: key, type (features | fields | action | jobs | summary | custom), phase (a key of getPhases()),
     * position (the order within its phase), title, intro (one line: what the step is for), introMore (the rest),
     * features (shown when one is chosen; EVERY_STORE for all), required (true, or the key of a feature - the store
     * cannot sell without the step while that feature is chosen), since (the version that added the step: stores
     * that set up before it see it as new), class (the step's own class, '' for a shipped definition), links (label
     * => URL) and, by type, fields, sections, neededFields, fieldsFor, roles, rolesFor, compliance, part and
     * parts*, task and taskLabel, model and recordId, and the texts of its guide (StepGuides).
     *
     * @return array<string, array<string, mixed>> step key => definition
     */
    #[LegacyName('ConfigboxSetupAssistant::getSteps')]
    public function getAll(): array
    {
        if ($this->steps !== null) {
            return $this->steps;
        }

        // Seeded, so code the definitions call that asks for the phases does not come back here.
        $this->phases = $this->setupPhases->getShipped();

        $steps = $this->shippedSteps->get();

        // The steps that are classes: the shipped ones (licence, business, prices, your AI helper) and a store's own
        // from its customization folder, which replace a shipped step of the same key.
        $classes = [];
        foreach ($this->stepClasses->getAll() as $key => $stepObject) {
            $steps[$key] = \array_merge(['type' => 'custom'], $stepObject->getDefinition(), ['class' => \get_class($stepObject)]);
            $classes[$key] = true;
        }

        $guides = $this->stepGuides->getAll();
        $news = $this->stepGuides->getNewsLines();

        foreach ($steps as $key => $step) {
            if (!isset($classes[$key])) {
                $step += $guides[$key] ?? [];
            }
            if (!isset($step['news']) && isset($news[$key])) {
                $step['news'] = $news[$key];
            }
            $steps[$key] = $step;
        }

        $phases = $this->setupPhases->getShipped();

        [$steps, $phases] = $this->askStore($steps, $phases);

        $this->phases = $phases;

        foreach ($steps as $key => $step) {
            $step['key'] = $key;
            $defaults = self::DEFAULTS;
            $defaults['title'] = $key;
            $step += $defaults;

            $phase = $step['phase'];
            if (!(\is_string($phase) || \is_int($phase)) || !isset($phases[$phase])) {
                KLog::log('Setup step "' . $key . '" names the phase "' . StepValues::text($phase) . '", which there is not - it shows under the first phase.', 'warning');
                $step['phase'] = (string) \key($phases);
            }

            $stepObject = $this->stepClasses->get((string) $key);
            if ($stepObject && $step['class'] === \get_class($stepObject) && !$stepObject->isAvailable()) {
                $step['available'] = false;
            }

            $steps[$key] = $step;
        }

        $this->steps = $this->inOrder($steps, $phases);

        return $this->steps;
    }

    /**
     * @return array<string, mixed>|null The step, also by a key it had before; null for one there is none of
     */
    #[LegacyName('ConfigboxSetupAssistant::getStep')]
    public function get(string $key): ?array
    {
        return $this->getAll()[$this->stepKeys->resolve($key)] ?? null;
    }

    /**
     * The phases the steps are grouped in, in order: key => title, icon (a Font Awesome class), position. A store
     * adds one through onConfigboxGetSetupSteps.
     *
     * @return array<array-key, mixed>
     */
    #[LegacyName('ConfigboxSetupAssistant::getPhases')]
    public function getPhases(): array
    {
        if ($this->phases !== null) {
            return $this->phases;
        }

        if ($this->steps === null) {
            $this->getAll();

            return $this->phases ?? [];
        }

        return $this->setupPhases->getShipped();
    }

    /**
     * Forgets the steps worked out for this request (a test that adds a customization step while it runs).
     */
    #[LegacyName('ConfigboxSetupAssistant::forgetSteps')]
    public function forget(): void
    {
        $this->steps = null;
        $this->phases = null;
        $this->stepClasses->forget();
    }

    /**
     * A store's own steps and phases, and its changes to the shipped ones. Handlers get both arrays by reference:
     * add a step (a definition array, like the shipped ones - give it a phase and a position), change one (move it,
     * add a property of the store's own to its `fields`), or unset one. A phase is key => title, icon (a Font
     * Awesome class), position.
     *
     * @param array<string, array<string, mixed>> $steps
     * @param array<array-key, mixed>             $phases
     * @return array{array<string, array<string, mixed>>, array<array-key, mixed>} The steps and the phases after
     *                                                                               the store's handlers
     */
    protected function askStore(array $steps, array $phases): array
    {
        KenedoObserver::triggerEvent('onConfigboxGetSetupSteps', [&$steps, &$phases]);

        return [$steps, $phases];
    }

    /**
     * In the phases' order, and by position within a phase; the order they were defined in breaks a tie.
     *
     * @param array<string, array<string, mixed>> $steps
     * @param array<array-key, mixed>             $phases
     * @return array<string, array<string, mixed>>
     */
    protected function inOrder(array $steps, array $phases): array
    {
        $phaseOrder = \array_flip(\array_keys($phases));
        $definedOrder = \array_flip(\array_keys($steps));

        \uksort($steps, static function ($a, $b) use ($steps, $phaseOrder, $definedOrder): int {
            $byPhase = ($phaseOrder[StepValues::text($steps[$a]['phase'])] ?? 0) - ($phaseOrder[StepValues::text($steps[$b]['phase'])] ?? 0);
            if ($byPhase !== 0) {
                return $byPhase;
            }
            $byPosition = StepValues::number($steps[$a]['position']) - StepValues::number($steps[$b]['position']);

            return ($byPosition !== 0) ? $byPosition : ($definedOrder[$a] - $definedOrder[$b]);
        });

        return $steps;
    }
}
