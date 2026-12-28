<?php

declare(strict_types=1);

namespace Extensions\SSO\App\Models;

use App\Models\Concerns\HasUuids;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Links a person at the identity provider (issuer + subject) to a solidtime user.
 *
 * @property string $id
 * @property string $user_id
 * @property string $issuer
 * @property string $subject
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 *
 * @method static Builder<SSOIdentity> query()
 */
class SSOIdentity extends Model
{
    use HasUuids;

    protected $table = 'sso_identities';

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
