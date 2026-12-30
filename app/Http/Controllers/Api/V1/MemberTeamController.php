<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\V1\MemberTeam\MemberTeamIndexRequest;
use App\Http\Requests\V1\MemberTeam\MemberTeamStoreRequest;
use App\Http\Requests\V1\MemberTeam\MemberTeamUpdateRequest;
use App\Http\Resources\V1\MemberTeam\MemberTeamCollection;
use App\Http\Resources\V1\MemberTeam\MemberTeamResource;
use App\Models\MemberTeam;
use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class MemberTeamController extends Controller
{
    protected function checkPermission(Organization $organization, string $permission, ?MemberTeam $memberTeam = null): void
    {
        parent::checkPermission($organization, $permission);
        if ($memberTeam !== null && $memberTeam->organization_id !== $organization->getKey()) {
            throw new AuthorizationException('Team does not belong to organization');
        }
    }

    /**
     * Get teams
     *
     * @operationId getMemberTeams
     *
     * @throws AuthorizationException
     */
    public function index(Organization $organization, MemberTeamIndexRequest $request): MemberTeamCollection
    {
        $this->checkPermission($organization, 'member-teams:view');

        $memberTeams = MemberTeam::query()
            ->whereBelongsTo($organization, 'organization')
            ->with(['members'])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(config('app.pagination_per_page_default'));

        return new MemberTeamCollection($memberTeams);
    }

    /**
     * Create team
     *
     * @throws AuthorizationException
     *
     * @operationId createMemberTeam
     */
    public function store(Organization $organization, MemberTeamStoreRequest $request): MemberTeamResource
    {
        $this->checkPermission($organization, 'member-teams:create');

        $memberTeam = new MemberTeam;
        $memberTeam->name = $request->getName();
        $memberTeam->organization()->associate($organization);
        DB::transaction(function () use ($memberTeam, $request): void {
            $memberTeam->save();
            $memberTeam->members()->sync($request->getMemberIds());
        });

        return new MemberTeamResource($memberTeam->load('members'));
    }

    /**
     * Update team
     *
     * @throws AuthorizationException
     *
     * @operationId updateMemberTeam
     */
    public function update(Organization $organization, MemberTeam $memberTeam, MemberTeamUpdateRequest $request): MemberTeamResource
    {
        $this->checkPermission($organization, 'member-teams:update', $memberTeam);

        $memberTeam->name = $request->getName();
        DB::transaction(function () use ($memberTeam, $request): void {
            $memberTeam->save();
            $memberTeam->members()->sync($request->getMemberIds());
        });

        return new MemberTeamResource($memberTeam->load('members'));
    }

    /**
     * Delete team
     *
     * Only deletes the team, its members and their time entries stay.
     *
     * @throws AuthorizationException
     *
     * @operationId deleteMemberTeam
     */
    public function destroy(Organization $organization, MemberTeam $memberTeam): JsonResponse
    {
        $this->checkPermission($organization, 'member-teams:delete', $memberTeam);

        $memberTeam->delete();

        return response()->json(null, 204);
    }
}
