<?php

declare(strict_types=1);

use App\Console\Commands\CheckUpcomingPostConnections;
use App\Console\Commands\NotifyDuePlannedPosts;
use App\Console\Commands\ProcessScheduledPosts;
use App\Enums\Notification\Type as NotificationType;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\Status as PostStatus;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Jobs\PublishPost;
use App\Jobs\PublishToSocialPlatform;
use App\Jobs\SendNotification;
use App\Jobs\VerifyUpcomingPostConnections;
use App\Mail\PlannedPostDue;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\PostPlatformMetaRules;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create([
        'account_id' => $this->user->account_id,
        'user_id' => $this->user->id,
    ]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
});

function plannedChannel(Workspace $workspace, Platform $platform = Platform::Instagram): SocialAccount
{
    return SocialAccount::factory()->planned()->create([
        'workspace_id' => $workspace->id,
        'platform' => $platform,
    ]);
}

function plannedPost(SocialAccount $account, User $author, array $attributes = []): Post
{
    return Post::factory()->forAccount($account)->create([
        'user_id' => $author->id,
        'status' => PostStatus::Scheduled,
        'scheduled_at' => now()->subMinute(),
        ...$attributes,
    ]);
}

test('an admin adds a planned channel without connecting it', function () {
    $this->actingAs($this->user)
        ->postJson(route('app.channels.planned.store'), [
            'platform' => Platform::Instagram->value,
            'name' => 'Company Instagram',
            'username' => '@company',
        ])
        ->assertCreated()
        ->assertJsonPath('created', true);

    $account = $this->workspace->socialAccounts()->sole();

    expect($account->status)->toBe(Status::Planned)
        ->and($account->isPlanned())->toBeTrue()
        ->and($account->platform)->toBe(Platform::Instagram)
        ->and($account->display_name)->toBe('Company Instagram')
        ->and($account->username)->toBe('company')
        ->and($account->access_token)->toBe('')
        ->and($account->platform_user_id)->toStartWith('planned:')
        ->and($account->posting_goal)->not->toBeNull();
});

test('a planned channel needs a network and a name', function () {
    $this->actingAs($this->user)
        ->postJson(route('app.channels.planned.store'), ['platform' => 'myspace', 'name' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['platform', 'name']);

    expect($this->workspace->socialAccounts()->count())->toBe(0);
});

test('only members who manage channels can add a planned channel', function (string $access) {
    $this->actingAs(workspaceMember($this->workspace, $access))
        ->postJson(route('app.channels.planned.store'), [
            'platform' => Platform::LinkedIn->value,
            'name' => 'Team page',
        ])
        ->assertForbidden();

    expect($this->workspace->socialAccounts()->count())->toBe(0);
})->with(['member', 'approval']);

test('the scheduler never publishes a due post on a planned channel', function () {
    $planned = plannedPost(plannedChannel($this->workspace), $this->user);
    $connected = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id]);
    $regular = Post::factory()->forAccount($connected)->create([
        'user_id' => $this->user->id,
        'status' => PostStatus::Scheduled,
        'scheduled_at' => now()->subMinute(),
    ]);

    $this->artisan(ProcessScheduledPosts::class)->assertSuccessful();

    Queue::assertPushed(PublishPost::class, fn (PublishPost $job): bool => $job->post->is($regular));
    Queue::assertNotPushed(PublishPost::class, fn (PublishPost $job): bool => $job->post->is($planned));

    expect($planned->fresh()->status)->toBe(PostStatus::Scheduled);
});

test('publishing a planned-channel post now leaves it due and ready to post by hand', function () {
    $post = plannedPost(plannedChannel($this->workspace), $this->user, [
        'status' => PostStatus::Publishing,
        'scheduled_at' => null,
    ]);

    (new PublishPost($post))->handle();

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Scheduled)
        ->and($post->scheduled_at)->not->toBeNull()
        ->and($post->scheduled_at->isFuture())->toBeFalse()
        ->and($post->publish_status)->toBe(PublishStatus::Pending);

    Queue::assertNotPushed(PublishToSocialPlatform::class);
});

test('the author is reminded once when a planned-channel post is due', function () {
    $post = plannedPost(plannedChannel($this->workspace), $this->user);
    plannedPost(plannedChannel($this->workspace, Platform::LinkedIn), $this->user, ['scheduled_at' => now()->addDay()]);

    $this->artisan(NotifyDuePlannedPosts::class)->assertSuccessful();
    $this->artisan(NotifyDuePlannedPosts::class)->assertSuccessful();

    Queue::assertPushed(SendNotification::class, 1);
    Queue::assertPushed(SendNotification::class, fn (SendNotification $job): bool => $job->user->is($this->user)
        && $job->type === NotificationType::PlannedPostDue
        && $job->mailable instanceof PlannedPostDue
        && $job->mailable->post->is($post));

    expect($post->fresh()->due_reminder_sent_at)->not->toBeNull();
});

test('a rescheduled planned-channel post is reminded again at its new time', function () {
    $post = plannedPost(plannedChannel($this->workspace), $this->user, ['due_reminder_sent_at' => now()]);

    $post->update(['scheduled_at' => now()->addHour()]);

    expect($post->fresh()->due_reminder_sent_at)->toBeNull();
});

test('posts on connected channels get no planned reminder', function () {
    $connected = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id]);
    Post::factory()->forAccount($connected)->create([
        'user_id' => $this->user->id,
        'status' => PostStatus::Scheduled,
        'scheduled_at' => now()->subMinute(),
    ]);

    $this->artisan(NotifyDuePlannedPosts::class)->assertSuccessful();

    Queue::assertNotPushed(SendNotification::class);
});

test('marking a planned-channel post as posted settles it as published', function () {
    $post = plannedPost(plannedChannel($this->workspace), $this->user);

    $this->actingAs($this->user)
        ->put(route('app.posts.mark-posted', $post), ['url' => 'https://instagram.com/p/abc'])
        ->assertRedirect();

    $post->refresh();

    expect($post->status)->toBe(PostStatus::Published)
        ->and($post->publish_status)->toBe(PublishStatus::Published)
        ->and($post->platform_url)->toBe('https://instagram.com/p/abc')
        ->and($post->published_at)->not->toBeNull();

    Queue::assertPushed(SendNotification::class, fn (SendNotification $job): bool => $job->type === NotificationType::PostPublished);
});

test('a draft on a planned channel can be marked as posted without a link', function () {
    $post = plannedPost(plannedChannel($this->workspace), $this->user, [
        'status' => PostStatus::Draft,
        'scheduled_at' => null,
    ]);

    $this->actingAs($this->user)
        ->put(route('app.posts.mark-posted', $post))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($post->fresh()->status)->toBe(PostStatus::Published)
        ->and($post->fresh()->platform_url)->toBeNull();
});

test('only planned-channel posts can be marked as posted', function () {
    $connected = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id]);
    $post = Post::factory()->forAccount($connected)->create([
        'user_id' => $this->user->id,
        'status' => PostStatus::Scheduled,
        'scheduled_at' => now()->addHour(),
    ]);

    $this->actingAs($this->user)
        ->put(route('app.posts.mark-posted', $post))
        ->assertSessionHasErrors('post');

    expect($post->fresh()->status)->toBe(PostStatus::Scheduled);
});

test('members who need approval cannot mark a post as posted', function () {
    $post = plannedPost(plannedChannel($this->workspace), $this->user);

    $this->actingAs(workspaceMember($this->workspace, 'approval'))
        ->put(route('app.posts.mark-posted', $post))
        ->assertForbidden();

    expect($post->fresh()->status)->toBe(PostStatus::Scheduled);
});

test('a planned channel is never checked against the network', function () {
    plannedPost(plannedChannel($this->workspace), $this->user, ['scheduled_at' => now()->addMinutes(20)]);

    $this->artisan(CheckUpcomingPostConnections::class)->assertSuccessful();

    Queue::assertNotPushed(VerifyUpcomingPostConnections::class);
});

test('choices only the network can list are not required on a planned channel', function (Platform $platform) {
    $planned = plannedChannel($this->workspace, $platform);
    $connected = SocialAccount::factory()->create(['workspace_id' => $this->workspace->id, 'platform' => $platform]);

    expect(PostPlatformMetaRules::requiredMetaViolation($planned, []))->toBeNull()
        ->and(PostPlatformMetaRules::requiredMetaViolation($connected, []))->not->toBeNull();
})->with([Platform::Pinterest, Platform::Discord, Platform::TikTok]);

function connectPlannedChannel(Workspace $workspace, SocialAccount $planned, Platform $platform, string $platformUserId): SocialAccount
{
    return SocialAccount::connectIdentity($workspace, $platform, $platformUserId, [
        'username' => 'real_handle',
        'display_name' => 'Real account',
        'access_token' => 'token',
        'status' => Status::Connected,
        'error_message' => null,
        'disconnected_at' => null,
    ], $planned);
}

test('connecting a planned channel keeps its posts on the now connected channel', function () {
    $planned = plannedChannel($this->workspace);
    $upcoming = plannedPost($planned, $this->user, ['scheduled_at' => now()->addDay()]);
    $draft = plannedPost($planned, $this->user, ['status' => PostStatus::Draft, 'scheduled_at' => null]);

    $connected = connectPlannedChannel($this->workspace, $planned, Platform::Instagram, 'ig-123');

    expect($connected->id)->toBe($planned->id)
        ->and($connected->status)->toBe(Status::Connected)
        ->and($connected->isPlanned())->toBeFalse()
        ->and($connected->platform_user_id)->toBe('ig-123')
        ->and($connected->display_name)->toBe('Real account')
        ->and($upcoming->fresh()->social_account_id)->toBe($planned->id)
        ->and($upcoming->fresh()->status)->toBe(PostStatus::Scheduled)
        ->and($draft->fresh()->social_account_id)->toBe($planned->id);
});

test('posts that were due and never marked as posted become drafts when the channel connects', function () {
    $planned = plannedChannel($this->workspace);
    $overdue = plannedPost($planned, $this->user, ['scheduled_at' => now()->subHour()]);
    $posted = plannedPost($planned, $this->user, ['scheduled_at' => now()->subDay()]);
    $this->actingAs($this->user)->put(route('app.posts.mark-posted', $posted));

    connectPlannedChannel($this->workspace, $planned, Platform::Instagram, 'ig-123');

    expect($overdue->fresh()->status)->toBe(PostStatus::Draft)
        ->and($posted->fresh()->status)->toBe(PostStatus::Published);

    $this->artisan(ProcessScheduledPosts::class)->assertSuccessful();

    Queue::assertNotPushed(PublishPost::class);
});

test('a planned channel hands its posts to the channel already connected for that account', function () {
    $existing = SocialAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'platform' => Platform::Instagram,
        'platform_user_id' => 'ig-123',
    ]);
    $planned = plannedChannel($this->workspace);
    $post = plannedPost($planned, $this->user, ['scheduled_at' => now()->addDay()]);

    $connected = connectPlannedChannel($this->workspace, $planned, Platform::Instagram, 'ig-123');

    expect($connected->id)->toBe($existing->id)
        ->and(SocialAccount::query()->find($planned->id))->toBeNull()
        ->and($post->fresh()->social_account_id)->toBe($existing->id)
        ->and($post->fresh()->status)->toBe(PostStatus::Scheduled);
});

test('a planned channel connected through another way of the network moves its posts to that way', function () {
    $planned = plannedChannel($this->workspace, Platform::Instagram);
    $post = plannedPost($planned, $this->user, ['scheduled_at' => now()->addDay()]);

    $connected = connectPlannedChannel($this->workspace, $planned, Platform::InstagramFacebook, 'ig-456');

    expect($connected->id)->toBe($planned->id)
        ->and($connected->platform)->toBe(Platform::InstagramFacebook)
        ->and($post->fresh()->platform)->toBe(Platform::InstagramFacebook);
});

test('a planned channel of another network is left alone by a connect', function () {
    $planned = plannedChannel($this->workspace, Platform::LinkedIn);

    $connected = connectPlannedChannel($this->workspace, $planned, Platform::X, 'x-1');

    expect($connected->id)->not->toBe($planned->id)
        ->and($planned->fresh()->isPlanned())->toBeTrue();
});

test('networks without a developer app are offered as planned channels', function () {
    config([
        'services.instagram.client_id' => null,
        'services.facebook.client_id' => null,
        'services.linkedin-openid.client_id' => null,
        'services.x.client_id' => 'x-client',
    ]);

    $options = collect(Platform::connectableOptions())->keyBy('value');

    expect(data_get($options, 'instagram.has_credentials'))->toBeFalse()
        ->and(data_get($options, 'linkedin.has_credentials'))->toBeFalse()
        ->and(data_get($options, 'x.has_credentials'))->toBeTrue()
        ->and(data_get($options, 'bluesky.has_credentials'))->toBeTrue()
        ->and(data_get($options, 'mastodon.has_credentials'))->toBeTrue();
});

test('instagram offers only the ways this install can log in with', function () {
    config([
        'trypost.platforms.instagram.enabled' => true,
        'trypost.platforms.instagram-facebook.enabled' => true,
        'services.instagram.client_id' => null,
        'services.facebook.client_id' => 'facebook-app',
    ]);

    $instagram = collect(Platform::connectableOptions())->firstWhere('value', Platform::Instagram->value);

    expect(data_get($instagram, 'has_credentials'))->toBeTrue()
        ->and(data_get($instagram, 'connect_methods'))->toBe([Platform::InstagramFacebook->value]);
});
