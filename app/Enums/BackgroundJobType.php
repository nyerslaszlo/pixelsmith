<?php

namespace App\Enums;

enum BackgroundJobType: string
{
    case Submission = 'submission';
    case Reconciliation = 'reconciliation';
}
