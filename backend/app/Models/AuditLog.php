<?php

namespace App\Models;

use App\Enums\AuditActionSource;
use App\Enums\AuditLogStatus;
use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use BelongsToBrand, HasFactory;

    protected $fillable = [
        'tool_name',
        'action_source',
        'arguments',
        'result',
        'status',
        'duration_ms',
        'error_code',
    ];

    protected function casts(): array
    {
        return [
            'arguments' => 'array',
            'result' => 'array',
            'status' => AuditLogStatus::class,
            'action_source' => AuditActionSource::class,
            'duration_ms' => 'integer',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function administrator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
