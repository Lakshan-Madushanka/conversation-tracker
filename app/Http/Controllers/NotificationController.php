<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ListNotificationsRequest;
use App\Http\Resources\NotificationResource;
use App\Http\Resources\NotificationSummaryResource;
use App\Models\User;
use App\Queries\NotificationInbox;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The learner's notification inbox.
 *
 * The filter lives in the address so a shared or reloaded link opens the same
 * list, and the variant totals are read without it so the chips keep counting
 * what is actually waiting. Nothing here is shared on every page: the bell asks
 * for its own summary.
 */
final class NotificationController extends Controller
{
    public function __invoke(ListNotificationsRequest $request, NotificationInbox $inbox): Response
    {
        /** @var User $user */
        $user = $request->user();
        $variant = $request->variant();

        return Inertia::render('Notifications', [
            'items' => NotificationResource::collection(
                $inbox->paginate($user, $variant, $request->pageNumber()),
            ),
            'counts' => NotificationSummaryResource::chips($inbox->counts($user)),
            'filters' => ['variant' => $variant?->value],
        ]);
    }
}
