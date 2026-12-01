<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\PrintAgent;
use App\Models\PrintJob;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The print agent's API. The agent sends its token as a bearer token, polls for jobs and reports
 * back. A token only ever sees its own restaurant's jobs for its own printers.
 *
 *   GET  /api/v1/print-agent/jobs            up to 20 queued jobs, marked sent
 *   POST /api/v1/print-agent/jobs/{id}       {"status": "done"} or {"status": "failed", "error": "..."}
 */
final class PrintAgentController
{
    private function agent(Request $request): PrintAgent
    {
        $token = (string) $request->bearerToken();
        $agent = $token === '' ? null : PrintAgent::withoutTenancy()->where('token_hash', hash('sha256', $token))->first();
        abort_if($agent === null, 401);

        return $agent;
    }

    public function jobs(Request $request): JsonResponse
    {
        $found = $this->agent($request);
        $tenant = Tenant::query()->findOrFail($found->tenant_id);

        return $tenant->run(function () use ($found, $request): JsonResponse {
            $agent = PrintAgent::query()->findOrFail($found->id);
            $agent->forceFill(['last_seen_at' => now(), 'version' => mb_substr((string) $request->header('X-Agent-Version'), 0, 24) ?: $agent->version])->save();

            $jobs = PrintJob::query()->with('printer')->where('status', 'queued')
                ->whereHas('printer', fn ($q) => $q->where('print_agent_id', $agent->id)->where('is_active', true))
                ->orderBy('id')->limit(20)->get();
            PrintJob::query()->whereKey($jobs->modelKeys())->update(['status' => 'sent']);
            PrintJob::query()->whereKey($jobs->modelKeys())->increment('attempts');

            return response()->json(['jobs' => $jobs->map(fn (PrintJob $j) => [
                'id' => $j->id, 'kind' => $j->kind, 'content' => $j->content,
                'printer' => ['name' => $j->printer?->name, 'connection' => $j->printer?->connection, 'host' => $j->printer?->host, 'port' => $j->printer?->port, 'paper_mm' => $j->printer?->paper_mm],
            ])->values()]);
        });
    }

    public function report(Request $request, int $job): JsonResponse
    {
        $found = $this->agent($request);
        $data = $request->validate(['status' => ['required', 'in:done,failed'], 'error' => ['nullable', 'string', 'max:255']]);

        return Tenant::query()->findOrFail($found->tenant_id)->run(function () use ($found, $job, $data): JsonResponse {
            $record = PrintJob::query()->whereHas('printer', fn ($q) => $q->where('print_agent_id', $found->id))->findOrFail($job);
            $record->forceFill(['status' => $data['status'], 'error' => $data['error'] ?? null])->save();

            return response()->json(['ok' => true]);
        });
    }
}
