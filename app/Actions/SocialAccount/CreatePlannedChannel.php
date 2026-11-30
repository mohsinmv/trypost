<?php

declare(strict_types=1);

namespace App\Actions\SocialAccount;

use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Str;

/**
 * A planned channel lets a team plan, write and schedule posts for a network
 * before (or without) connecting it. It has no token: TryPost never sends
 * anything through it. Due posts wait on the calendar until someone posts them
 * by hand and marks them as posted (MarkPostAsPosted).
 */
class CreatePlannedChannel
{
    /**
     * @param  array{platform: string, name: string, username?: string|null}  $data
     */
    public static function execute(Workspace $workspace, User $user, array $data): SocialAccount
    {
        $name = trim((string) data_get($data, 'name'));
        $username = ltrim(trim((string) data_get($data, 'username')), '@');

        $account = $workspace->socialAccounts()->create([
            'platform' => Platform::from(data_get($data, 'platform')),
            // Unique per workspace and network, and never a real network id, so a
            // later connect of the real account never matches it by accident.
            'platform_user_id' => 'planned:'.Str::uuid7(),
            'username' => $username !== '' ? $username : null,
            'display_name' => $name,
            'access_token' => '',
            'status' => Status::Planned,
        ]);

        ApplyChannelDefaults::execute($account, $user->timezone ?? $workspace->owner?->timezone);

        return $account;
    }
}
