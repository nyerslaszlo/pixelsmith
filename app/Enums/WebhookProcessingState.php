<?php

namespace App\Enums;

enum WebhookProcessingState: string
{
    case Processed = 'processed';
    case UnknownGeneration = 'unknown_generation';
    case TerminalConflict = 'terminal_conflict';
    case Failed = 'failed';
}
