<?php

namespace PlanParts\VinOemCatalog\Exceptions;

/** The session ended in state `error`: error_code vin_not_found, or the catalog source did not answer. */
class SessionFailedException extends ApiException
{
    public static function fromState(array $data): self
    {
        $code = (string) ($data['error_code'] ?? 'session_error');

        return new self((string) ($data['error_message'] ?? 'The catalog source did not answer. Please try again in a few minutes.'), 200, $code);
    }

    public function vinNotFound(): bool
    {
        return $this->errorCode() === 'vin_not_found';
    }
}
