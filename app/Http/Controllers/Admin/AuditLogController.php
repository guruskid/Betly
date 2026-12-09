<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'action' => ['nullable', 'string', 'max:120'],
            'user' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        return view('admin.audit-logs.index', [
            'filters' => $filters,
            'logs' => AuditLog::query()
                ->with('user:id,name,email')
                ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
                ->when($filters['user'] ?? null, fn ($query, $userId) => $query->where('user_id', $userId))
                ->latest('created_at')
                ->latest('id')
                ->paginate(30)
                ->withQueryString(),
            'actions' => AuditLog::query()
                ->select('action')
                ->distinct()
                ->orderBy('action')
                ->pluck('action'),
        ]);
    }
}
