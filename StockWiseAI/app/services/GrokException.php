<?php
declare(strict_types=1);

/** Error from the Grok API; getMessage() is safe to show to users. */
final class GrokException extends RuntimeException
{
    public bool $endpointMissing = false;

    public function __construct(string $message, public readonly int $status = 0, public readonly string $apiMessage = '')
    {
        parent::__construct($message, $status);
    }

    /** True when the error says the requested model does not exist / is not available for this key. */
    public function isModelError(): bool
    {
        $m = strtolower($this->apiMessage);
        return in_array($this->status, [400, 404], true) && str_contains($m, 'model')
            && (str_contains($m, 'not found') || str_contains($m, 'does not exist') || str_contains($m, 'not available') || str_contains($m, 'invalid') || str_contains($m, 'access'));
    }
}
