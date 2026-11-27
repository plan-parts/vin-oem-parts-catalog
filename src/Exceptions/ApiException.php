<?php

namespace PlanParts\VinOemCatalog\Exceptions;

use RuntimeException;
use Throwable;

/** An answer of the plan.parts API that is not a success. */
class ApiException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $status = 0,
        private readonly string $errorCode = 'ERROR',
        ?Throwable $previous = null,
        private readonly array $fields = [],
        private readonly ?string $requestId = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    /** HTTP status (0 when no answer came). */
    public function status(): int
    {
        return $this->status;
    }

    /** error.code of the answer: INVALID_PARAMETERS, SESSION_NOT_FOUND, INSUFFICIENT_TOKENS, UPSTREAM_ERROR, … */
    public function errorCode(): string
    {
        return $this->errorCode;
    }

    /** Field → messages for INVALID_PARAMETERS. */
    public function fields(): array
    {
        return $this->fields;
    }

    public function requestId(): ?string
    {
        return $this->requestId;
    }
}
