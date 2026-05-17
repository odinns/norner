<?php

declare(strict_types=1);

namespace App\Actions\Huginn;

final readonly class BuildPersonalMemoryPackResult
{
    public function __construct(
        public string $path,
        public int $documentCount,
        public bool $jsonlWritten,
    ) {}
}
