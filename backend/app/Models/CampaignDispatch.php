<?php

namespace App\Models;

use App\Enums\DispatchStatus;
use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignDispatch extends Model
{
    use BelongsToBrand, HasFactory;

    protected $fillable = [
        'total_recipients',
        'delivered_count',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'status' => DispatchStatus::class,
            'total_recipients' => 'integer',
            'delivered_count' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
