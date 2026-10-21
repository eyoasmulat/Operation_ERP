<?php

namespace App\Enums;

enum CustomerPartyType: string
{
    case Organization = 'organization';
    case Individual = 'individual';
}
