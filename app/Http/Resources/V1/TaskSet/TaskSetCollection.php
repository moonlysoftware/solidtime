<?php

declare(strict_types=1);

namespace App\Http\Resources\V1\TaskSet;

use Illuminate\Http\Resources\Json\ResourceCollection;

class TaskSetCollection extends ResourceCollection
{
    /**
     * The resource that this resource collects.
     *
     * @var string
     */
    public $collects = TaskSetResource::class;
}
