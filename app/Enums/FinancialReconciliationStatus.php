<?php

namespace App\Enums;

enum FinancialReconciliationStatus: string
{
    case Match = 'match';
    case Mismatch = 'mismatch';
    case Unavailable = 'unavailable';
}
