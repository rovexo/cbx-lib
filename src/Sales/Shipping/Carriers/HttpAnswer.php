<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * What came back for a call; status 0 and the error where nothing did.
 */
class HttpAnswer
{
    public function __construct(
        public readonly int $status,
        public readonly string $body = '',
        public readonly string $error = ''
    ) {
    }

    public function isOk(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * The answer's data.
     *
     * @throws CarrierProblem Where the carrier did not answer, refused, or sent no JSON
     */
    public function json(): Row
    {
        if ($this->status === 0) {
            throw new CarrierProblem(CarrierProblem::UNREACHABLE, ($this->error !== '') ? $this->error : 'No answer.');
        }
        if (!$this->isOk()) {
            $kind = \in_array($this->status, [401, 403], true) ? CarrierProblem::SETTINGS : CarrierProblem::ANSWER;
            throw new CarrierProblem($kind, 'HTTP ' . $this->status . ': ' . \mb_substr(\trim($this->body), 0, 500));
        }

        $data = \json_decode($this->body, true);
        if (!\is_array($data)) {
            throw new CarrierProblem(CarrierProblem::ANSWER, 'The answer is no JSON.');
        }

        return new Row($data);
    }
}
