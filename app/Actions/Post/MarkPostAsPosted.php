<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Enums\Post\Status as PostStatus;
use App\Models\Post;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Someone posted a planned-channel post by hand: record it as published (with
 * the live link when they have one) and settle it through
 * FinalizePostPublication, like any post TryPost published itself, so the
 * calendar, notifications and recurring series all move on as usual.
 */
class MarkPostAsPosted
{
    /** Stands in for the network's post id, which a hand-made post never reports. */
    public const string PLATFORM_POST_ID_PREFIX = 'manual:';

    public static function execute(Post $post, ?string $url = null): void
    {
        DB::transaction(function () use ($post, $url): void {
            $locked = Post::query()
                ->with('socialAccount')
                ->whereKey($post->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isOnPlannedChannel()) {
                throw ValidationException::withMessages([
                    'post' => __('posts.planned.errors.not_planned'),
                ]);
            }

            if (! in_array($locked->status, [PostStatus::Draft, PostStatus::Scheduled], true)) {
                throw ValidationException::withMessages([
                    'post' => __('posts.planned.errors.not_markable'),
                ]);
            }

            $locked->markPublicationPublished(self::PLATFORM_POST_ID_PREFIX.$locked->id, filled($url) ? $url : null);
        });

        app(FinalizePostPublication::class)->handle($post);
    }
}
