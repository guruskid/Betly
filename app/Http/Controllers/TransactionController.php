<?php

namespace App\Http\Controllers;

use App\Models\PaymentCheckout;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $filters = $request->validate([
            'status' => ['nullable', 'in:pending,completed,failed,cancelled,refunded'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'highlight' => ['nullable', 'string', 'max:128'],
        ]);

        $highlightReference = $filters['highlight'] ?? null;
        unset($filters['highlight']);

        $transactions = PaymentCheckout::query()
            ->with('plan')
            ->where('user_id', $user->id)
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $completed = PaymentCheckout::query()
            ->where('user_id', $user->id)
            ->where('status', 'completed');

        $highlight = null;

        if (! empty($highlightReference)) {
            $highlight = PaymentCheckout::query()
                ->with('plan')
                ->where('user_id', $user->id)
                ->where('reference', $highlightReference)
                ->where('status', 'completed')
                ->first();
        }

        return view('dashboard.transactions', [
            'transactions' => $transactions,
            'filters' => $filters,
            'highlight' => $highlight,
            'summary' => [
                'spent' => (float) (clone $completed)->sum('amount'),
                'payments' => (clone $completed)->count(),
                'pending' => PaymentCheckout::query()
                    ->where('user_id', $user->id)
                    ->where('status', 'pending')
                    ->count(),
                'last_paid' => (clone $completed)->latest('completed_at')->value('completed_at'),
            ],
        ]);
    }
}
