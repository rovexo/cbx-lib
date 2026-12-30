<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KLink;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Where one step stands, live: done, something missing, waiting to be looked at, or set aside for later - from
 * the step's own class, the setup checklist, the scheduled jobs' records and what the owner saved.
 *
 * A store replaces this class with `CbxCustom\Store\SetupAssistant\StepStates`.
 */
class StepStates
{
    public const DONE = 'done';
    public const TODO = 'todo';
    public const REVIEW = 'review';
    public const SKIPPED = 'skipped';

    public function __construct(
        protected StoreSteps $storeSteps,
        protected SetupMemory $memory,
        protected StepClasses $stepClasses,
        protected SetupChecklist $checklist,
        protected SetupCompliance $compliance,
        protected SetupJobs $jobs,
        protected StepKeys $stepKeys
    ) {
    }

    /**
     * @return array<string, mixed> state (done | todo | review | skipped), items (what is still missing: key,
     *                              level, title, problem, problemItems, fixLink, fixLabel, fixTask, field,
     *                              toThisStep - its fix is this very step), jobs (jobs step: the needed jobs with
     *                              their state and cron line), fromShop (done from the shop's data, not saved in
     *                              the assistant), isNew (came with a version after the one the store last went
     *                              through), required, badge, badgeType
     */
    #[LegacyName('ConfigboxSetupAssistant::getStepState')]
    public function getOf(string $key): array
    {
        $key = $this->stepKeys->resolve($key);
        $step = $this->storeSteps->get($key);
        $state = $this->memory->get();

        $items = [];
        $jobs = [];
        $out = ['state' => self::DONE, 'items' => [], 'jobs' => [], 'fromShop' => false, 'isNew' => false, 'required' => false];

        if ($step === null) {
            return $this->withBadge($out, $items, $jobs);
        }

        $out['required'] = (bool) $step['required'];

        $skipped = \in_array($key, $state['skipped'], true);
        $saved = \in_array($key, $state['done'], true);

        if ($step['type'] === 'features') {
            $out['state'] = $this->memory->hasChosen() ? self::DONE : self::REVIEW;

            return $this->withBadge($this->withNew($out, $step, $state['seenVersion']), $items, $jobs);
        }

        if ($step['type'] === 'summary') {
            $out['state'] = ($state['finishedAt'] !== 0) ? self::DONE : self::REVIEW;

            return $this->withBadge($out, $items, $jobs);
        }

        // A step of its own class says itself whether the shop's data answer it, and what is missing.
        $stepObject = ($step['class'] !== '') ? $this->stepClasses->get($key) : null;
        $fromData = null;

        if ($stepObject) {
            $fromData = $stepObject->isDoneFromData();

            foreach ($stepObject->getMissing() as $index => $missing) {
                $items[] = [
                    'key' => $key . '-' . $index,
                    'level' => SetupChecklist::LEVEL_IMPORTANT,
                    'title' => StepValues::text($missing['title']),
                    'problem' => StepValues::text($missing['problem'] ?? ''),
                    'problemItems' => [],
                    'fixLink' => '',
                    'fixLabel' => '',
                    'fixTask' => '',
                    'field' => StepValues::text($missing['field'] ?? ''),
                    'legalText' => StepValues::text($missing['legalText'] ?? ''),
                ];
            }
        }

        $checkKeys = $this->checklist->getKeysOfStep($key);

        // A reminder whose fix is this very step ("Continue in the setup assistant") says nothing on the step itself.
        // Compared with the route, not by a piece of the address: Magento's admin addresses do not carry the query.
        $ownUrl = $this->getRoute('index.php?option=com_configbox&controller=adminsetupassistant&step=' . \urlencode($key));

        foreach ($checkKeys as $checkKey) {
            $item = $this->checklist->run($checkKey);
            if ($item) {
                $items[] = [
                    'key' => $item->key ?? null,
                    'level' => $item->level ?? null,
                    'title' => $item->title ?? null,
                    'problem' => $item->problem ?? null,
                    'problemItems' => \array_values(StepValues::map($item->problemItems ?? [])),
                    'fixLink' => $item->fixLink ?? null,
                    'fixLabel' => $item->fixLabel ?? null,
                    'fixTask' => $item->fixTask ?? null,
                    'field' => $this->checklist->getFieldOf($checkKey),
                    'legalText' => StepValues::text($item->legalText ?? ''),
                    'toThisStep' => (($item->fixLink ?? null) !== '' && ($item->fixLink ?? null) === $ownUrl),
                ];
            }
        }

        $open = ($items !== []);

        // A check that only warns about the host (decidesStep false) does not make the step done when it passes.
        $isChecked = ($fromData !== null) || (\count(\array_filter($checkKeys, [$this->checklist, 'decidesStep'])) > 0);

        // The jobs step is checked by the jobs' own records; nothing to schedule is nothing to do.
        if ($step['type'] === 'jobs') {
            $isChecked = true;
            $jobs = $this->jobs->getAll();
            foreach ($jobs as $job) {
                if ($job['warning']) {
                    $open = true;
                }
            }
        }

        if ($fromData === false && !$open) {
            // The class says not yet, and names nothing: it waits to be saved.
            $out['state'] = $skipped ? self::SKIPPED : self::REVIEW;
        } elseif ($open) {
            // Something missing: "1 thing missing" - except on a step of its own class nobody has saved yet, which is
            // simply open (or Required) until it is.
            $untouched = ($stepObject && !$saved);
            $out['state'] = $skipped ? self::SKIPPED : ($untouched ? self::REVIEW : self::TODO);
        } elseif (!$isChecked) {
            // Nothing checks this step: it is done once the owner saved or confirmed it. The country step also once its
            // answers were confirmed with the disclaimer's tick (logged - also when it was saved on another way in).
            $done = $saved || ($step['type'] === 'compliance' && $this->compliance->isDisclaimerConfirmed());
            $out['state'] = $done ? self::DONE : ($skipped ? self::SKIPPED : self::REVIEW);
        }

        // Done without having been saved here: the shop had it before (an upgrade, the Settings).
        if ($out['state'] === self::DONE && !$saved) {
            $out['fromShop'] = true;
        }

        return $this->withBadge($this->withNew($out, $step, $state['seenVersion']), $items, $jobs);
    }

    /**
     * @param string $state One of DONE, TODO, REVIEW, SKIPPED
     * @return mixed What the progress list and the step say about it
     */
    #[LegacyName('ConfigboxSetupAssistant::getStateLabel')]
    public function getLabel(string $state): mixed
    {
        switch ($state) {
            case self::DONE:
                return KText::_('SETUP_ASSISTANT_STATE_DONE', 'Done');
            case self::TODO:
                return KText::_('SETUP_ASSISTANT_STATE_TODO', 'Needs you');
            case self::SKIPPED:
                return KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later');
        }

        return KText::_('SETUP_STATE_OPEN', 'Open');
    }

    /**
     * @param array{state: string, items: array{}, jobs: array{}, fromShop: bool, isNew: bool, required: bool} $out The answer so far
     * @param array<string, mixed> $step
     * @param string               $seenVersion The step set the store last went through
     * @return array{state: string, items: array{}, jobs: array{}, fromShop: bool, isNew: bool, required: bool} With isNew
     */
    protected function withNew(array $out, array $step, string $seenVersion): array
    {
        $since = StepValues::text($step['since']);

        $out['isNew'] = ($out['state'] !== self::DONE && $step['since'] !== '' && $seenVersion !== ''
            && \version_compare($since, $seenVersion, '>'));

        return $out;
    }

    /**
     * Adds what is missing and the jobs, and what the step's badge says (badge) and how it looks (badgeType: done,
     * todo, skipped, new, required, open).
     *
     * @param array{state: string, items: array{}, jobs: array{}, fromShop: bool, isNew: bool, required: bool} $out
     * @param list<array<string, mixed>> $items What is missing
     * @param list<array<string, mixed>> $jobs  The jobs step's jobs
     * @return array<string, mixed>
     */
    protected function withBadge(array $out, array $items, array $jobs): array
    {
        $badgeType = 'open';
        $badge = null;

        switch ($out['state']) {
            case self::DONE:
                $badgeType = 'done';
                $badge = $out['fromShop'] ? KText::_('SETUP_STATE_DONE_FROM_SHOP', 'Done · from your shop') : KText::_('SETUP_ASSISTANT_STATE_DONE', 'Done');
                break;

            case self::SKIPPED:
                $badgeType = 'skipped';
                $badge = KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later');
                break;

            case self::TODO:
                $count = \max(1, \count($items) + \count(\array_filter($jobs, static function (array $job): bool {
                    return !empty($job['warning']);
                })));
                $badgeType = 'todo';
                $badge = ($count === 1) ? KText::_('SETUP_STATE_ONE_MISSING', '1 thing missing') : \sprintf(StepValues::text(KText::_('SETUP_STATE_N_MISSING', '%d things missing')), $count);
                // One thing with a short name ("Legal texts"): the badge names it - "Legal texts missing"
                if ($count === 1 && \count($items) === 1) {
                    $name = \trim(\strip_tags(StepValues::text($items[0]['title'])));
                    if ($name !== '' && \mb_strlen($name) <= 24 && !\preg_match('/\d/', $name)) {
                        $badge = \sprintf(StepValues::text(KText::_('SETUP_STATE_NAMED_MISSING', '%s missing')), $name);
                    }
                }
                break;

            default:
                if ($out['isNew']) {
                    $badgeType = 'new';
                    $badge = KText::_('SETUP_STATE_NEW', 'New');
                } elseif ($out['required']) {
                    $badgeType = 'required';
                    $badge = KText::_('SETUP_STATE_REQUIRED', 'Required');
                } else {
                    $badge = KText::_('SETUP_STATE_OPEN', 'Open');
                }
        }

        return [
            'state' => $out['state'],
            'items' => $items,
            'jobs' => $jobs,
            'fromShop' => $out['fromShop'],
            'isNew' => $out['isNew'],
            'required' => $out['required'],
            'badgeType' => $badgeType,
            'badge' => $badge,
        ];
    }

    /**
     * @return mixed The back-office address of a screen
     */
    protected function getRoute(string $url): mixed
    {
        return KLink::getRoute($url, false);
    }
}
