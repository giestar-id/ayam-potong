<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Controller;
use App\Models\CashFlow;
use App\Services\CashFlowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashFlowController extends Controller
{
    public function __construct(
        protected CashFlowService $cashFlowService
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $request->user()?->isOwner()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya pemilik (owner) yang memiliki akses ke catatan arus kas.',
            ], 403);
        }

        $query = CashFlow::query();

        if ($request->filled('type')) {
            $type = $request->query('type');
            $query->where('type', $type);
            if ($type === 'income' && ! $request->boolean('include_sales')) {
                $query->whereNull('reference_type');
            }
        } else {
            // Saat menampilkan daftar umum arus kas, kecualikan pemasukan otomatis dari kasir
            // agar halaman Pemasukan hanya menampilkan pemasukan di luar kasir.
            $query->where(function ($q) {
                $q->where('type', 'expense')
                    ->orWhere(function ($inc) {
                        $inc->where('type', 'income')->whereNull('reference_type');
                    });
            });
        }

        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('transaction_date', [$request->query('start_date'), $request->query('end_date')]);
        }

        $flows = $query->latest('transaction_date')->latest('id')->paginate(25);

        return response()->json([
            'success' => true,
            'data' => $flows,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (! $request->user()?->isOwner()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya pemilik (owner) yang memiliki akses untuk mencatat arus kas manual.',
            ], 403);
        }

        $validated = $request->validate([
            'type' => 'required|in:income,expense',
            'category' => 'required|in:sales,debt_payment,stock_purchase,production_cost,payroll,operational_utility,other',
            'amount' => 'required|numeric|gt:0',
            'description' => 'required|string|max:500',
            'transaction_date' => 'nullable|date',
        ]);

        if ($validated['type'] === 'expense') {
            $flow = $this->cashFlowService->createManualExpense(
                $validated['category'],
                (float) $validated['amount'],
                $validated['description'],
                $validated['transaction_date'] ?? null
            );
        } else {
            $flow = $this->cashFlowService->createManualIncome(
                (float) $validated['amount'],
                $validated['description'],
                $validated['transaction_date'] ?? null
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Catatan arus kas berhasil disimpan.',
            'data' => $flow,
        ], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if (! $request->user()?->isOwner()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya pemilik (owner) yang memiliki hak akses untuk menghapus catatan arus kas.',
            ], 403);
        }

        $flow = CashFlow::findOrFail($id);

        try {
            $this->cashFlowService->deleteManualEntry($flow);

            return response()->json([
                'success' => true,
                'message' => 'Catatan kas manual berhasil dihapus.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
