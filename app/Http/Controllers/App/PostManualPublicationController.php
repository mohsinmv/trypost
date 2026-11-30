<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Post\MarkPostAsPosted;
use App\Http\Requests\App\Post\MarkPostAsPostedRequest;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;

/**
 * Settles a planned-channel post someone posted on the network by hand.
 */
class PostManualPublicationController extends Controller
{
    public function store(MarkPostAsPostedRequest $request, Post $post): RedirectResponse
    {
        $this->authorize('update', $post);
        $this->authorize('publishDirectly', $post->workspace);

        MarkPostAsPosted::execute($post, $request->validated('url'));

        return back();
    }
}
