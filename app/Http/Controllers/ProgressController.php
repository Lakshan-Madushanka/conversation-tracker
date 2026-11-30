<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\ProgressOverviewResource;
use App\Queries\ProgressOverview;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProgressController extends Controller
{
    public function __invoke(Request $request, ProgressOverview $overview): Response
    {
        return Inertia::render(
            'progress/Index',
            ProgressOverviewResource::make($overview->for($request))->resolve(),
        );
    }
}
