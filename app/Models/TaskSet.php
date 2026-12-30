<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasUuids;
use Database\Factories\TaskSetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A named list of tasks that can be copied to projects. The copies are normal tasks,
 * changing or deleting a task set does not change them.
 *
 * @property string $id
 * @property string $name
 * @property bool $is_default
 * @property array<int, array{name: string, estimated_time: int|null}> $tasks
 * @property string $organization_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Organization $organization
 *
 * @method static TaskSetFactory factory()
 */
class TaskSet extends Model
{
    /** @use HasFactory<TaskSetFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'name' => 'string',
        'is_default' => 'boolean',
        'tasks' => 'array',
    ];

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }
}
