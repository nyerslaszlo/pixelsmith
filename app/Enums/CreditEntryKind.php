<?php

namespace App\Enums;

enum CreditEntryKind: string
{
    case Purchase = 'purchase';
    case Charge = 'charge';
}
