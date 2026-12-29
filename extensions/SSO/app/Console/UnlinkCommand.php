<?php

declare(strict_types=1);

namespace Extensions\SSO\App\Console;

use App\Models\User;
use Extensions\SSO\App\Models\SSOIdentity;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class UnlinkCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'sso:unlink { email : The email of the user in solidtime }';

    /**
     * @var string
     */
    protected $description = 'Remove the link between a user and the identity provider. The next SSO login links the user again by email.';

    public function handle(): int
    {
        $email = $this->argument('email');
        $user = User::query()
            ->whereRaw('lower(email) = ?', [is_string($email) ? Str::lower($email) : ''])
            ->where('is_placeholder', '=', false)
            ->first();
        if ($user === null) {
            $this->error('User not found.');

            return self::FAILURE;
        }

        $deleted = SSOIdentity::query()->where('user_id', '=', $user->getKey())->delete();
        $this->info($deleted > 0 ? 'User unlinked.' : 'The user was not linked.');

        return self::SUCCESS;
    }
}
