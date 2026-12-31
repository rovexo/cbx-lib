<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Tasks;

use ConfigboxApiResponse;
use KenedoPlatform;
use KLog;
use KText;
use Rovexo\CbxCore\Customer\SignIn\SafeReturnUrls;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Framework\Http\JsonResponse;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Mvc\Controller;
use Rovexo\CbxCore\Framework\Security\FormTokens;
use Rovexo\CbxCore\Framework\Security\RequestGuard;

/**
 * Answers a request that a task's guard does not allow (Framework\Security\RequestGuard).
 *
 * A browser that opened the address as a page goes back to where it came from, with a message. Everybody else gets a
 * status: 405 for what was no POST, 403 for a POST without the form token. That one carries the session's token, and
 * configbox/server sends the request once more with it (a page that was open while the session ended, a page from a
 * full-page cache). A page of another site cannot read the answer, so it learns nothing.
 */
class UnguardedRequests
{
    public function __construct(
        protected RequestGuard $guard,
        protected FormTokens $formTokens,
        protected SafeReturnUrls $safeUrls,
        protected BareAnswer $bareAnswer,
        protected CurrentRequest $currentRequest
    ) {
    }

    /**
     * @param string $controllerClass For the log
     * @param string $guard One of Controller::GUARD_*
     */
    public function refuse(string $controllerClass, string $task, string $guard): void
    {
        KLog::log('Refused ' . $controllerClass . '::' . $task . ' (guard "' . $guard . '"): ' . $this->guard->describeRequest(), 'authorization');

        if ($guard === Controller::GUARD_LINK) {
            $this->refuseLink();
        } elseif (!$this->guard->isPost()) {
            $this->refuseMethod();
        } else {
            $answer = ConfigboxApiResponse::forbidden('FORM_TOKEN_INVALID', $this->formTokens->getRefusalMessage())
                ->addMeta('formToken', $this->formTokens->getToken());

            if ($this->guard->isPlainFormPost()) {
                $answer->sendOrRedirect('', $this->getCameFrom());
            } else {
                $this->sendAlone($answer);
            }
        }
    }

    protected function refuseLink(): void
    {
        $message = KText::_('REQUEST_GUARD_OTHER_SITE', 'A link on another website tried to do this in the shop. Nothing was changed.');

        if ($this->guard->isPageLoad()) {
            $this->goTo('', $message);

            return;
        }

        $this->sendAlone(ConfigboxApiResponse::forbidden('CROSS_SITE_REQUEST', $message));
    }

    protected function refuseMethod(): void
    {
        $message = KText::_('REQUEST_GUARD_NEEDS_BUTTON', 'This can only be done with a button on the page. Nothing was changed.');

        if ($this->guard->isPageLoad()) {
            $this->goTo($this->getCameFrom(), $message);

            return;
        }

        $this->sendAlone(ConfigboxApiResponse::problem(405, 'METHOD_NOT_ALLOWED', $message), ['Allow' => 'POST']);
    }

    /**
     * For a script: the JSON and nothing else, also when its address did not say output_mode=view_only. The host would
     * put such an answer into its page.
     *
     * @param array<string, string> $headers
     */
    protected function sendAlone(ConfigboxApiResponse $answer, array $headers = []): void
    {
        $platform = KenedoPlatform::p();

        if ($this->currentRequest->get()->getOutputMode() === Request::OUTPUT_ALONE) {
            foreach ($headers as $name => $value) {
                $platform->setResponseHeader($name, $value);
            }

            $answer->send();

            return;
        }

        $response = $answer->toResponse();
        $this->bareAnswer->sendToMachine($response->getBody(), $response->getStatus(), JsonResponse::TYPE_PROBLEM . '; charset=utf-8', $headers);
        $platform->endRequest();
    }

    /**
     * @param string $url Empty: the start page
     */
    protected function goTo(string $url, string $message): void
    {
        $platform = KenedoPlatform::p();
        $platform->sendSystemMessage($message, 'error');
        $platform->redirect($url !== '' ? $url : $platform->getUrlBase());
    }

    protected function getCameFrom(): string
    {
        return $this->safeUrls->toSafe($this->guard->getReferer());
    }
}
