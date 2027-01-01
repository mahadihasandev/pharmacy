<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Party */
final class PartyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'name' => $this->name,
            'short_name' => $this->short_name,
            'mobile' => $this->mobile,
            'email' => $this->email,
            'address' => $this->address,
            'bin_no' => $this->bin_no,
            'opening_balance' => (float) $this->opening_balance,
            'current_due' => (float) (array_key_exists('current_due', $this->resource->getAttributes())
                ? $this->resource->getAttributes()['current_due']
                : 0),
            'is_walk_in' => $this->is_walk_in,
            'is_active' => $this->is_active,
            'account' => $this->whenLoaded('account', fn (): ?array => $this->account ? [
                'id' => $this->account->id,
                'code' => $this->account->code,
                'name' => $this->account->name,
            ] : null),
        ];
    }
}
