<?php

namespace App\Services\AiBreakdown;

use RuntimeException;

/** AI の案を作れなかった。メッセージはそのまま利用者に出す */
class AiBreakdownException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 502, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
