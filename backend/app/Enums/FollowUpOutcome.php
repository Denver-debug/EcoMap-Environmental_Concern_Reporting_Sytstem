<?php

namespace App\Enums;

enum FollowUpOutcome: string
{
    case Reopened = 'reopened';
    case KeptResolved = 'kept_resolved';
}
