<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ContentFeedService;
use App\Services\ContentSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private readonly ContentFeedService $contentFeedService)
    {
        //
    }

    /**
     * Display the current user's content feed.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('Dashboard', [
            'feed' => Inertia::scroll($this->contentFeedService->paginateForUser($user)),
        ]);
    }

    /**
     * Fetch the latest content for all sources tracked by the current user.
     */
    public function refresh(Request $request, ContentSyncService $contentSyncService): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $result = $contentSyncService->syncForUser($user);

        if ($result['failed'] > 0) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Some content could not be refreshed. Please try again later.'),
            ]);
        } else {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => __('Content refreshed.'),
            ]);
        }

        return back();
    }
}
