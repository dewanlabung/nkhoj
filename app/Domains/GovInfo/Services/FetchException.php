<?php

namespace App\Domains\GovInfo\Services;

/** A message safe to show to an administrator. */
class FetchException extends \RuntimeException
{
    public function __construct(string $message, public readonly ?int $status = null)
    {
        parent::__construct($message);
    }
}
