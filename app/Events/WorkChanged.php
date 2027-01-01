<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class WorkChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public string $type,
        public int $userId,
        public int $id,
        public bool $revision = false,
    ) {}
}
