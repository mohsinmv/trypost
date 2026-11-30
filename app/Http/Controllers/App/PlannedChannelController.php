<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\SocialAccount\CreatePlannedChannel;
use App\Http\Requests\App\Channel\StorePlannedChannelRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class PlannedChannelController extends Controller
{
    public function store(StorePlannedChannelRequest $request): JsonResponse
    {
        $account = CreatePlannedChannel::execute(
            $request->user()->currentWorkspace,
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'account_id' => $account->id,
            'created' => true,
        ], Response::HTTP_CREATED);
    }
}
