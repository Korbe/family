<?php

namespace App\Enums;

enum ReportStatus: string
{
    case Open = 'open';
    case Doing = 'doing';
    case Done = 'done';
    case Declined = 'declined';

    public const ACTIVE = [self::Open, self::Doing];
}
