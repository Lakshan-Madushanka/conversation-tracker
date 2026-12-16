<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Notifications\MarkAllNotificationsRead;
use App\Actions\Notifications\MarkNotificationRead;
use App\Http\Resources\NotificationResource;
use App\Http\Resources\NotificationSummaryResource;
use App\Models\User;
use App\Queries\NotificationInbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The inbox reads and writes the chrome makes on its own.
 *
 * The bell polls the summary rather than carrying unread counts in a shared
 * prop, so a screen that never shows a notice pays nothing for one. Marking a
 * notice read answers with no content: the interface reloads the props it has,
 * and a repeated click is not an error.
 */
final class NotificationApiController extends Controller
{
    public function __construct(private readonly NotificationInbox $inbox) {}

    public function summary(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $summary = new NotificationSummaryResource([
            'unread_count' => $this->inbox->unreadCount($user),
            'counts' => $this->inbox->counts($user),
            'alerts' => $this->inbox->alerts($user),
        ]);

        return response()->json($summary->resolve($request));
    }

    /** The six newest notices, unfiltered, for the open bell. */
    public function recent(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'items' => NotificationResource::collection($this->inbox->preview($user))->resolve(),
        ]);
    }

    public function read(Request $request, MarkNotificationRead $mark, string $notification): Response
    {
        /** @var User $user */
        $user = $request->user();

        $mark->handle($user, $notification);

        return response()->noContent();
    }

    public function readAll(Request $request, MarkAllNotificationsRead $mark): Response
    {
        /** @var User $user */
        $user = $request->user();

        $mark->handle($user);

        return response()->noContent();
    }
}
