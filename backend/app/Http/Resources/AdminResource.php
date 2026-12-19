<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'brand_id' => $this->brand_id,
            'brand' => [
                'id' => $this->brand->id,
                'name' => $this->brand->name,
            ],
        ];
    }
}
