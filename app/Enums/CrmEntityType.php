<?php

namespace App\Enums;

enum CrmEntityType: string
{
    case Lead = 'lead';
    case Contact = 'contact';
    case Organization = 'organization';
    case Customer = 'customer';
    case Opportunity = 'opportunity';
}
