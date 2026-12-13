<?php

namespace App\Http\Resources;

use App\Models\Secret;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A secret as the admin dashboard polls it: counters and state only, never the content.
 *
 * @mixin Secret
 */
class SecretResource extends JsonResource
{
    /**
     * @return array{
     *     id: string,
     *     read_count: int,
     *     fetch_count: int,
     *     max_views: ?int,
     *     first_read_at: ?string,
     *     expire_at: ?string,
     *     is_revoked: bool,
     *     is_expired: bool,
     *     has_reached_max_views: bool,
     *     is_accessible: bool
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'read_count' => $this->read_count,
            'fetch_count' => $this->fetch_count,
            'max_views' => $this->max_views,
            'first_read_at' => $this->first_read_at?->toIso8601String(),
            'expire_at' => $this->expire_at?->toIso8601String(),
            'is_revoked' => $this->isRevoked(),
            'is_expired' => $this->isExpired(),
            'has_reached_max_views' => $this->hasReachedMaxViews(),
            'is_accessible' => $this->isAccessible(),
        ];
    }
}
