<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentCheckout;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class RevenueController extends Controller
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:pending,completed,failed,cancelled,refunded'],
            'plan' => ['nullable', 'integer', 'exists:plans,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $revenueBase = PaymentCheckout::query()->where('status', 'completed');

        $this->applyCompletedRange($revenueBase, $filters);

        $totalRevenue = (float) (clone $revenueBase)->sum('amount');
        $completedPayments = (clone $revenueBase)->count();
        $averageOrder = $completedPayments > 0 ? $totalRevenue / $completedPayments : 0.0;

        $byPlan = (clone $revenueBase)
            ->with('plan')
            ->get(['id', 'plan_id', 'amount'])
            ->groupBy('plan_id')
            ->map(fn ($rows) => [
                'plan' => $rows->first()?->plan?->name ?? 'Removed plan',
                'revenue' => (float) $rows->sum('amount'),
                'transactions' => $rows->count(),
            ])
            ->sortByDesc('revenue')
            ->values();

        $monthly = $this->monthlyRevenue();

        $transactions = PaymentCheckout::query()
            ->with(['user', 'plan'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['plan'] ?? null, fn ($query, $plan) => $query->where('plan_id', $plan))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->when($filters['q'] ?? null, function (Builder $query, string $search): void {
                $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('reference', 'like', "%{$search}%")
                        ->orWhereHas('user', fn (Builder $user) => $user
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $now = Carbon::now();

        return view('admin.revenue.index', [
            'filters' => $filters,
            'plans' => Plan::query()->orderBy('sort_order')->get(['id', 'name']),
            'transactions' => $transactions,
            'byPlan' => $byPlan,
            'monthly' => $monthly,
            'stats' => [
                'total' => $totalRevenue,
                'completed' => $completedPayments,
                'average' => $averageOrder,
                'today' => $this->completedTotal($now->copy()->startOfDay(), $now->copy()->endOfDay()),
                'week' => $this->completedTotal($now->copy()->startOfWeek(), $now->copy()->endOfWeek()),
                'month' => $this->completedTotal($now->copy()->startOfMonth(), $now->copy()->endOfMonth()),
                'pending' => PaymentCheckout::query()->where('status', 'pending')->count(),
                'failed' => PaymentCheckout::query()->whereIn('status', ['failed', 'cancelled'])->count(),
                'active_subscriptions' => Subscription::query()->active()->count(),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyCompletedRange(Builder $query, array $filters): void
    {
        $query->when($filters['from'] ?? null, fn (Builder $inner, $from) => $inner->whereDate('completed_at', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $inner, $to) => $inner->whereDate('completed_at', '<=', $to));
    }

    private function completedTotal(Carbon $from, Carbon $to): float
    {
        return (float) PaymentCheckout::query()
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$from, $to])
            ->sum('amount');
    }

    /**
     * @return Collection<int, array{label: string, revenue: float, transactions: int}>
     */
    private function monthlyRevenue(): Collection
    {
        $start = Carbon::now()->subMonths(5)->startOfMonth();

        $grouped = PaymentCheckout::query()
            ->where('status', 'completed')
            ->where('completed_at', '>=', $start)
            ->get(['completed_at', 'amount'])
            ->groupBy(fn (PaymentCheckout $checkout): string => $checkout->completed_at?->format('Y-m') ?? 'unknown');

        return collect(range(5, 0))
            ->map(function (int $offset) use ($grouped): array {
                $month = Carbon::now()->subMonths($offset)->startOfMonth();
                $rows = $grouped->get($month->format('Y-m'), collect());

                return [
                    'label' => $month->format('M Y'),
                    'revenue' => (float) $rows->sum('amount'),
                    'transactions' => $rows->count(),
                ];
            })
            ->values();
    }
}
