<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Tasks;

use Exception;
use KLog;
use ReflectionMethod;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Framework\Mvc\Controller;

/**
 * What the name of a task says: which method it is, whether it changes something, whether it is one of the record tasks
 * that the base controller has for every screen.
 */
class TaskNames
{
    /** The record tasks that only read */
    protected const READING = ['edit', 'getRecord', 'getRecords'];

    public function __construct(protected CurrentRequest $currentRequest)
    {
    }

    /**
     * The name a task's method was declared with. PHP finds methods in any case, so `task=GETRECORDS` runs getRecords():
     * everything that compares task names gets the one spelling, and a request cannot slip past a comparison.
     *
     * @throws Exception 404 when the controller has no such task
     */
    public function getDeclaredName(object $controller, string $task): string
    {
        if (!\method_exists($controller, $task)) {
            throw $this->refuse($task, 'does not exist in class');
        }

        $method = new ReflectionMethod($controller, $task);

        if (!$method->isPublic()) {
            throw $this->refuse($task, 'is not a public method');
        }

        return $method->getName();
    }

    /**
     * Whether a task is one of the record tasks exactly as the base controller has it. A controller that writes its own
     * version of one has taken the task over. An alias (`apply` calls `store`) counts only while everything it leads to
     * is the base controller's.
     */
    public function isGeneric(object $controller, string $task): bool
    {
        while (isset(Controller::GENERIC_RECORD_TASKS[$task])) {
            if ((new ReflectionMethod($controller, $task))->getDeclaringClass()->getName() !== Controller::class) {
                return false;
            }

            if (Controller::GENERIC_RECORD_TASKS[$task] === '') {
                return true;
            }

            $task = Controller::GENERIC_RECORD_TASKS[$task];
        }

        return false;
    }

    /**
     * @return string One of Controller::GUARD_*, for a task whose controller declares none
     */
    public function getGuard(string $task): string
    {
        $changes = isset(Controller::GENERIC_RECORD_TASKS[$task])
            ? !\in_array($task, self::READING, true)
            : $this->saysChange($task);

        return $changes ? Controller::GUARD_FORM : Controller::GUARD_NONE;
    }

    /**
     * Whether the first word of a name is one of Controller::STATE_CHANGING_VERBS: `ajaxDelete` counts as `delete`,
     * `release_invoice` as `release`.
     */
    public function saysChange(string $task): bool
    {
        if (\str_starts_with($task, 'ajax') && \strlen($task) > 4) {
            $task = \lcfirst(\substr($task, 4));
        }

        return \preg_match('/^[a-z]+/', $task, $match) === 1 && \in_array($match[0], Controller::STATE_CHANGING_VERBS, true);
    }

    /**
     * @return string For the log: `. Referer is ...` and `. Request URI was ...`, each when the request has one
     */
    public function describeOrigin(): string
    {
        $request = $this->currentRequest->get();
        $text = '';

        foreach (['HTTP_REFERER' => '. Referer is ', 'REQUEST_URI' => '. Request URI was '] as $key => $label) {
            $value = $request->getServer($key);

            if ($value !== '' && $value !== '0') {
                $text .= $label . $value;
            }
        }

        return $text;
    }

    protected function refuse(string $task, string $reason): Exception
    {
        $identifier = KLog::log(
            'Task "' . $task . '" was supplied, but ' . $reason . '. $_REQUEST variables were ' . \var_export($this->currentRequest->get()->getAll(), true) . $this->describeOrigin(),
            'warning'
        );

        return new Exception('Task not found. See ConfigBox error log file. Log entry identifier is ' . $identifier, 404);
    }
}
