<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Post\FinalizePostPublication;
use App\Enums\Post\Status as PostStatus;
use App\Models\Post;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class PublishPost implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public Post $post) {}

    public function handle(): void
    {
        if ($this->post->isOnPlannedChannel()) {
            // Nothing goes out through a planned channel. "Publish now" on one
            // lands back on the calendar as due, ready for someone to post it
            // by hand (NotifyDuePlannedPosts reminds them, MarkPostAsPosted settles it).
            $this->post->update([
                'status' => PostStatus::Scheduled,
                'scheduled_at' => $this->post->scheduled_at?->isPast() ? $this->post->scheduled_at : now(),
            ]);

            return;
        }

        $this->post->markAsPublishing();

        if (! $this->post->hasChannel()) {
            app(FinalizePostPublication::class)->handle($this->post);

            return;
        }

        PublishToSocialPlatform::dispatch($this->post);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('PublishPost job failed', [
            'post_id' => $this->post->id,
            'error' => $exception?->getMessage(),
        ]);

        app(FinalizePostPublication::class)->handle($this->post);
    }
}
