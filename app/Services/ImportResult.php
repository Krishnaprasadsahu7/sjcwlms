<?php

namespace App\Services;

final class ImportResult
{
    public int $created = 0;

    /** @var list<array{row:int, reason:string}> */
    public array $skipped = [];
}
