<?php
namespace BoltUtil\OpenCart;

/** Only these controlled codes may be exposed or logged. Never API bodies/secrets. */
final class Failure extends \RuntimeException
{
    public int $httpStatus;

    public function __construct(string $reason, int $httpStatus = 422)
    {
        parent::__construct($reason);
        $this->httpStatus = $httpStatus;
    }
}
