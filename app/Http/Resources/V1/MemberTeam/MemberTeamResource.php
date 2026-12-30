<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\MemberTeam;

use App\Http\Resources\V1\BaseResource;
use App\Models\Member;
use App\Models\MemberTeam;
use Illuminate\Http\Request;

/**
 * @property MemberTeam $resource
 */
class MemberTeamResource extends BaseResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, string|bool|int|null|array<int, string>>
     */
    public function toArray(Request $request): array
    {
        return [
            /** ID */
            'id' => $this->resource->id,
            /** Name */
            'name' => $this->resource->name,
            /** IDs of the members in the team */
            'member_ids' => $this->resource->members->map(fn (Member $member): string => $member->id)->values()->all(),
            /** When the team was created */
            'created_at' => $this->formatDateTime($this->resource->created_at),
            /** When the team was last updated */
            'updated_at' => $this->formatDateTime($this->resource->updated_at),
        ];
    }
}
