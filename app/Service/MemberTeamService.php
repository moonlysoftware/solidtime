<?php

declare(strict_types=1);

namespace App\Service;

use App\Models\Member;
use App\Models\MemberTeam;
use Illuminate\Database\Eloquent\Builder;

class MemberTeamService
{
    /**
     * Puts $toMember in every team of $fromMember, and takes $fromMember out of them.
     */
    public function moveTeamsToDifferentMember(Member $fromMember, Member $toMember): void
    {
        $memberTeams = MemberTeam::query()
            ->whereHas('members', function (Builder $builder) use ($fromMember): void {
                /** @var Builder<Member> $builder */
                $builder->whereKey($fromMember->getKey());
            })
            ->get();

        foreach ($memberTeams as $memberTeam) {
            // $toMember may already be in the team
            $memberTeam->members()->syncWithoutDetaching([$toMember->getKey()]);
            $memberTeam->members()->detach($fromMember->getKey());
        }
    }
}
