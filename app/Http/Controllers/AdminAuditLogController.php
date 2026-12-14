<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Queries\AuditLogListing;
use App\Support\AuditLogFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The audit viewer: one page of the append-only trail, narrowed by the actor,
 * action, subject and dates the admin chose.
 *
 * The screen only reads the trail. Reading it is not itself an event on the
 * trail, so an admin can inspect history without growing it.
 */
final class AdminAuditLogController extends Controller
{
    public function __invoke(Request $request, AuditLogListing $listing): Response
    {
        Gate::authorize('viewAny', AuditLog::class);

        $filters = AuditLogFilters::fromArray($request->query());

        return Inertia::render('admin/AuditLog', [
            'logs' => AuditLogResource::collection($listing->paginate($filters)),
            'filters' => $filters->toArray(),
            'actors' => array_map(
                static fn (AuditActorType $actor): array => [
                    'value' => $actor->value,
                    'label' => $actor->label(),
                ],
                AuditActorType::cases(),
            ),
            'actions' => array_map(
                static fn (AuditAction $action): array => [
                    'value' => $action->value,
                    'label' => $action->label(),
                    'channel' => $action->channel(),
                ],
                AuditAction::cases(),
            ),
            'subjects' => $listing->subjectTypes(),
        ]);
    }
}
