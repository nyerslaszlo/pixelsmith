<?php

namespace App\Enums;

enum CreditEntryKind: string
{
    case Purchase = 'purchase';
    case Charge = 'charge';
    case ChargeReversal = 'charge_reversal';
}
