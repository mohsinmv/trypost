<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Notification\Type as NotificationType;
use App\Jobs\SendNotification;
use App\Mail\PlannedPostDue;
use App\Models\Post;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * TryPost never publishes a post on a planned channel. When one reaches its
 * time, its author (or the workspace owner when the author has left) is asked
 * once to post it by hand and mark it as posted.
 */
class NotifyDuePlannedPosts extends Command
{
    protected $signature = 'posts:notify-due-planned';

    protected $description = 'Remind people to post the planned-channel posts that are due by hand';

    public function handle(): int
    {
        Post::query()
            ->awaitingDueReminder()
            ->with(['workspace.owner', 'user'])
            ->chunkById(100, function (Collection $posts): void {
                foreach ($posts as $post) {
                    $claimed = Post::query()
                        ->whereKey($post->id)
                        ->whereNull('due_reminder_sent_at')
                        ->toBase()
                        ->update(['due_reminder_sent_at' => now()]);

                    if (! $claimed) {
                        continue;
                    }

                    $recipient = $this->recipient($post);

                    if ($recipient === null) {
                        continue;
                    }

                    SendNotification::dispatch(
                        user: $recipient,
                        type: NotificationType::PlannedPostDue,
                        mailable: new PlannedPostDue($post),
                    );
                }
            });

        return self::SUCCESS;
    }

    private function recipient(Post $post): ?User
    {
        $author = $post->user;

        if ($author !== null && $post->workspace->members()->whereKey($author->id)->exists()) {
            return $author;
        }

        return $post->workspace->owner;
    }
}
