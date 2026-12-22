<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The schedule is still used by alerts; deleting it would silently turn them into "Always".
 */
class ScheduleInUse extends RuntimeException
{
    /**
     * @param  list<string>  $alertNames
     */
    public function __construct(public readonly array $alertNames)
    {
        parent::__construct('The schedule is used by alerts.');
    }
}
