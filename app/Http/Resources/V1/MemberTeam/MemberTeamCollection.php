<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\MemberTeam;

use Illuminate\Http\Resources\Json\ResourceCollection;

class MemberTeamCollection extends ResourceCollection
{
    /**
     * The resource that this resource collects.
     *
     * @var string
     */
    public $collects = MemberTeamResource::class;
}
