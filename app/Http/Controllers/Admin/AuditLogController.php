<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.audit-logs.index', [
            'filters' => $this->filters($request),
            'logs' => $this->filteredQuery($request)
                ->with('user:id,name,email')
                ->latest('created_at')
                ->latest('id')
                ->paginate(30)
                ->withQueryString(),
            'actions' => AuditLog::query()
                ->select('action')
                ->distinct()
                ->orderBy('action')
                ->pluck('action'),
            'resources' => AuditLog::query()
                ->whereNotNull('auditable_type')
                ->select('auditable_type')
                ->distinct()
                ->orderBy('auditable_type')
                ->pluck('auditable_type')
                ->mapWithKeys(fn (string $type): array => [$type => class_basename($type)]),
            'users' => User::query()
                ->whereIn('id', AuditLog::query()->whereNotNull('user_id')->select('user_id'))
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'stats' => [
                'total' => AuditLog::query()->count(),
                'today' => AuditLog::query()->whereDate('created_at', today())->count(),
                'actors' => AuditLog::query()->whereNotNull('user_id')->distinct('user_id')->count('user_id'),
                'actions' => AuditLog::query()->distinct('action')->count('action'),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filename = 'betly-audit-log-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($request): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['ID', 'Created at', 'Actor', 'Actor email', 'Action', 'Resource', 'Resource ID', 'IP address', 'User agent', 'Before', 'After']);

            $this->filteredQuery($request)
                ->with('user:id,name,email')
                ->latest('created_at')
                ->latest('id')
                ->chunk(500, function ($logs) use ($handle): void {
                    foreach ($logs as $log) {
                        fputcsv($handle, [
                            $log->id,
                            $log->created_at?->toIso8601String(),
                            $log->user?->name ?? 'System',
                            $log->user?->email,
                            $log->action,
                            class_basename($log->auditable_type ?? ''),
                            $log->auditable_id,
                            $log->ip_address,
                            $log->user_agent,
                            $log->before ? json_encode($log->before, JSON_UNESCAPED_SLASHES) : null,
                            $log->after ? json_encode($log->after, JSON_UNESCAPED_SLASHES) : null,
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, string|null>
     */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'action' => ['nullable', 'string', 'max:120'],
            'user' => ['nullable', 'integer', 'exists:users,id'],
            'resource' => ['nullable', 'string', 'max:191'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return [
            'q' => $validated['q'] ?? null,
            'action' => $validated['action'] ?? null,
            'user' => isset($validated['user']) ? (string) $validated['user'] : null,
            'resource' => $validated['resource'] ?? null,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
        ];
    }

    private function filteredQuery(Request $request): Builder
    {
        $filters = $this->filters($request);

        return AuditLog::query()
            ->when($filters['q'], function (Builder $query, string $search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';

                $query->where(function (Builder $nested) use ($term): void {
                    $nested->where('action', 'like', $term)
                        ->orWhere('ip_address', 'like', $term)
                        ->orWhere('user_agent', 'like', $term)
                        ->orWhere('auditable_type', 'like', $term);
                });
            })
            ->when($filters['action'], fn (Builder $query, string $action) => $query->where('action', $action))
            ->when($filters['user'], fn (Builder $query, string $userId) => $query->where('user_id', $userId))
            ->when($filters['resource'], fn (Builder $query, string $resource) => $query->where('auditable_type', $resource))
            ->when($filters['from'], fn (Builder $query, string $from) => $query->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['to'], fn (Builder $query, string $to) => $query->where('created_at', '<=', Carbon::parse($to)->endOfDay()));
    }
}
