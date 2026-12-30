<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use Exception;
use InterfaceKenedoPlatform;
use KenedoDatabase;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Database\Shared\SharedKenedoDatabase;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Http\Responses;
use Rovexo\CbxCore\Framework\Http\TaskEnded;
use Rovexo\CbxCore\Framework\Kernel;

/**
 * The platform object from before the contracts (`KenedoPlatform::p()`), for a host that brings none: every method a
 * store or the component may still call is here and is answered by the contract that has it now. New code asks the
 * contract.
 *
 * A host on its way to the contracts has its old platform class extend this one. What the class still declares
 * answers as before, for the contracts too; what is deleted there is answered by the host's service - or, when
 * the host brings none, by "there is none" (LegacyPlatform::has() does not count what only passes a question on).
 *
 * The methods below ask no contract, because CBX does itself what they were for, or nobody needs it. All that ask
 * one are in OldPlatformForwards: that is how LegacyPlatform tells them apart.
 */
class OldPlatform implements InterfaceKenedoPlatform
{
    use OldPlatformForwards;

    /** (The platform classes of the hosts have a $db of their own.) */
    protected ?KenedoDatabase $cbxDatabase = null;

    /**
     * What the host does at the start is in Host::start().
     *
     * @return void
     */
    public function initialize()
    {
    }

    /**
     * @return KenedoDatabase
     */
    public function &getDb()
    {
        $this->cbxDatabase ??= Cbx::container()->has(SharedConnection::class) ? Cbx::get(SharedKenedoDatabase::class) : new KenedoDatabase();

        return $this->cbxDatabase;
    }

    /**
     * Inside a task it ends the task with a redirect as its answer. Outside of one there is nobody in CBX to give an
     * answer to: a host that calls code of CBX outside of Kernel::handle() catches TaskEnded and sends the response
     * that is in it.
     *
     * @return never
     * @throws TaskEnded
     */
    public function redirect(mixed $url, mixed $httpCode = 303)
    {
        $url = LegacyPlatform::toString($url);
        $status = LegacyPlatform::toInt($httpCode);

        Cbx::get(Kernel::class)->endTaskWithRedirect($url, $status);

        throw new TaskEnded(Cbx::get(Responses::class)->redirect($url, $status));
    }

    /**
     * Ends the task with what it has echoed as its whole answer; outside of a task as redirect() does it.
     *
     * @return never
     * @throws TaskEnded
     */
    public function endRequest(mixed $code = 0)
    {
        Cbx::get(Kernel::class)->endTaskWithOutput();

        // What was echoed outside of a task is with the host already
        throw new TaskEnded(Cbx::get(Responses::class)->captured('')->setStreamed(true)->setComplete(true));
    }

    /**
     * @return true Nothing here can end the process, so a task always ends by exception
     */
    public function endsTasksByExceptionByDefault()
    {
        return true;
    }

    /**
     * @return string One of Request::OUTPUT_*
     */
    public function getOutputMode()
    {
        return Cbx::get(Request::class)->getOutputMode();
    }

    /**
     * The host's delivery (Http\ResponseDelivery) puts an answer into its page. Whoever calls this one gets the output
     * as it is.
     *
     * @param mixed $output
     * @return void
     */
    public function renderOutput(&$output)
    {
        echo LegacyPlatform::toString($output);
    }

    /**
     * @return never
     * @throws Exception The host shows its error page for it
     */
    public function raiseError(mixed $errorCode, mixed $errorMessage)
    {
        throw new Exception(LegacyPlatform::toString($errorMessage), LegacyPlatform::toInt($errorCode));
    }

    /**
     * An event of the host's. CBX has events of its own (KenedoObserver) and never fires one of these.
     *
     * @return array<array-key, mixed> What the host's listeners answered: none
     */
    public function triggerEvent(mixed $eventName, mixed $data)
    {
        return [];
    }

    /**
     * @return void
     */
    public function autoload(mixed $className, mixed $classPath)
    {
        include_once LegacyPlatform::toString($classPath);
    }

    /**
     * @return void
     */
    public function registerShutdownFunction(mixed $callback)
    {
        if (\is_callable($callback)) {
            Cbx::get(Kernel::class)->atEndOfRequest($callback);
        }
    }

    /**
     * @template T of object
     * @param class-string<T> $contract
     * @return T|null Null when the host does not have it
     */
    protected function optional(string $contract): ?object
    {
        return Cbx::container()->has($contract) ? Cbx::get($contract) : null;
    }
}
