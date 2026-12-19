<?php

namespace App\Enums;

enum AuditLogStatus: string
{
    case Success = 'success';
    case Failed = 'failed';
    case Rejected = 'rejected';
}
