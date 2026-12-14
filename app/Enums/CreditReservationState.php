<?php

namespace App\Enums;

enum CreditReservationState: string
{
    case Active = 'active';
    case Settled = 'settled';
    case Released = 'released';
}
