<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SportsApiLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

class SystemLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'provider' => ['nullable', 'string', 'max:80'],
            'success' => ['nullable', 'in:0,1'],
        ]);

        $logs = SportsApiLog::query()
            ->when($filters['provider'] ?? null, fn ($query, $provider) => $query->where('provider', $provider))
            ->when(isset($filters['success']), fn ($query) => $query->where('success', (bool) $filters['success']))
            ->latest('created_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.logs.index', [
            'logs' => $logs,
            'filters' => $filters,
            'providers' => SportsApiLog::query()->select('provider')->distinct()->orderBy('provider')->pluck('provider'),
            'applicationLog' => $this->tailApplicationLog(),
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function tailApplicationLog(): array
    {
        $path = storage_path('logs/laravel.log');

        if (! File::exists($path)) {
            return [];
        }

        $buffer = [];
        $file = new \SplFileObject($path, 'r');

        while (! $file->eof()) {
            $line = rtrim((string) $file->fgets());

            if ($line === '') {
                continue;
            }

            $buffer[] = $line;

            if (count($buffer) > 120) {
                array_shift($buffer);
            }
        }

        return $buffer;
    }
}
