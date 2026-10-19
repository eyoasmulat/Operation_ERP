<?php

namespace App\Exceptions;

use DomainException;

class LastAdministratorException extends DomainException
{
    public static function make(): self
    {
        return new self('This change was blocked because it would leave nobody able to manage access. Give another active user the access-management permissions first.');
    }
}
