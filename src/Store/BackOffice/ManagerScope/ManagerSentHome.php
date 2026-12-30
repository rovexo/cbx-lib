<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use Rovexo\CbxCore\Framework\Http\TaskEnded;

/**
 * A regional sales manager opened a screen that sends them to their home instead of refusing them (the
 * dashboard, the back office's start page): the task ends with the redirect in this (TaskGate).
 *
 * It is a TaskEnded, so the kernel answers with its response. A type of its own, so that the name from before
 * the namespaces can tell the gate's own end from one that something below the gate made.
 */
class ManagerSentHome extends TaskEnded
{
}
