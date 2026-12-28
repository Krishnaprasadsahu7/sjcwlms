<?php

namespace App\Services\Quiz;

final class ImportReport
{
    public int $added = 0;

    /** @var list<array{row:int, message:string}> */
    public array $errors = [];
}
