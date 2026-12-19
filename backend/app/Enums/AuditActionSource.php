<?php

namespace App\Enums;

enum AuditActionSource: string
{
    case AiTool = 'ai_tool';
    case AdministratorAction = 'administrator_action';
    case BackgroundQueue = 'background_queue';
}
