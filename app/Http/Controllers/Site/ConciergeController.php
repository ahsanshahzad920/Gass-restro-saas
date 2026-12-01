<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Support\Website\AiConciergeService;
use App\Support\Website\Website;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /api/v1/concierge on the restaurant's own host. Rate limited to 20 per IP per hour. */
final class ConciergeController
{
    public function __invoke(Request $request, Website $website, AiConciergeService $concierge): JsonResponse
    {
        abort_unless($website->enabled() && $website->flag('enable_ai'), 404);
        $data = $request->validate(['message' => ['required', 'string', 'max:300']]);

        return response()->json($concierge->ask($data['message']));
    }
}
