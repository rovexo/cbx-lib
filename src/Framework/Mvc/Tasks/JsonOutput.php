<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Tasks;

use ConfigboxJsonResponse;
use KenedoPlatform;
use KLog;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Kernel;

/**
 * JSON as a task's output. The host puts its page around everything unless the request asks for the output alone
 * (`output_mode=view_only`): the address of a JSON task needs it, and the log names a request that lacks it.
 */
class JsonOutput
{
    public function __construct(protected Kernel $kernel)
    {
    }

    /**
     * @param mixed $data A ConfigboxJsonResponse, or anything json_encode() takes
     */
    public function send(mixed $data, string $controllerName, string $task): void
    {
        KenedoPlatform::p()->setDocumentMimeType('application/json');
        $this->kernel->getPendingResponse()?->setContentType('application/json');

        $mode = KenedoPlatform::p()->getOutputMode();

        if ($mode !== Request::OUTPUT_ALONE) {
            KLog::log('Task "' . $task . '" of controller "' . $controllerName . '" sent a JSON response, but the request is not in the "view_only" output mode (it is "' . $mode . '"). The host will wrap the JSON in a full page and the caller will fail to parse it. Add output_mode=view_only to the request URL.', 'warning');
        }

        echo $data instanceof ConfigboxJsonResponse ? $data->toJson() : \json_encode($data);
    }
}
