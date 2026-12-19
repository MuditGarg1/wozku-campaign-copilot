<?php

namespace App\Models;

use App\Enums\CampaignStatus;
use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Campaign extends Model
{
    use BelongsToBrand, HasFactory;

    protected $fillable = [
        'name',
        'subject',
        'message',
    ];

    protected $attributes = [
        'status' => CampaignStatus::Draft->value,
    ];

    protected function casts(): array
    {
        return [
            'status' => CampaignStatus::class,
            'approved_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(Participant::class, 'campaign_recipients')
            ->withPivot('brand_id')
            ->withTimestamps();
    }

    public function campaignRecipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function campaignDeliveries(): HasMany
    {
        return $this->hasMany(CampaignDelivery::class);
    }

    public function dispatch(): HasOne
    {
        return $this->hasOne(CampaignDispatch::class);
    }
}
