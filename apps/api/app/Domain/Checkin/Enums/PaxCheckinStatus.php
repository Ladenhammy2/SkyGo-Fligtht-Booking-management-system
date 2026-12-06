<?php

declare(strict_types=1);

namespace App\Domain\Checkin\Enums;

enum PaxCheckinStatus: string
{
    case ToProcess = 'to_process';
    case CheckedIn = 'checked_in';
    case Boarded = 'boarded';
    case DocsIncomplete = 'docs_incomplete';
    case Offloaded = 'offloaded';
    case NoShow = 'no_show';
}
