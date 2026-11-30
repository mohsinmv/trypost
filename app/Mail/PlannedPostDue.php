<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Post;
use App\Support\Mail\PostPreview;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A post on a planned channel reached its time: TryPost does not publish it,
 * so its author is asked to post it on the network by hand and mark it as posted.
 */
class PlannedPostDue extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Post $post
    ) {}

    public function envelope(): Envelope
    {
        $this->post->loadMissing('socialAccount');

        return new Envelope(
            subject: __('mail.planned_post_due.subject', ['channel' => $this->channelName()]),
        );
    }

    public function content(): Content
    {
        $this->post->loadMissing('socialAccount');

        return new Content(
            view: 'mail.planned-post-due',
            with: [
                'title' => __('mail.planned_post_due.title'),
                'previewText' => __('mail.planned_post_due.preview'),
                'workspaceName' => $this->post->workspace->name,
                'channelName' => $this->channelName(),
                'publication' => [
                    'accountName' => $this->post->display_name,
                    'platform' => $this->post->platform,
                ],
                'postPreview' => PostPreview::from($this->post),
                'publishedUrl' => null,
                'url' => route('app.posts.edit', $this->post),
            ],
        );
    }

    /**
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }

    private function channelName(): string
    {
        return $this->post->socialAccount?->accountDisplayName() ?? (string) $this->post->display_name;
    }
}
