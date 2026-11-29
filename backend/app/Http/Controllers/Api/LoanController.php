<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLoanRequest;
use App\Http\Resources\LoanResource;
use App\Models\Item;
use App\Models\Loan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LoanController extends Controller
{
    /**
     * List loans, newest first, optionally only active or returned ones.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', Rule::in(['active', 'returned'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $loans = Loan::query()
            ->with(['item' => fn ($query) => $query->withActiveLoanQuantity(), 'user'])
            ->when($request->query('status') === 'active', fn ($query) => $query->whereNull('returned_at'))
            ->when($request->query('status') === 'returned', fn ($query) => $query->whereNotNull('returned_at'))
            ->latest('id')
            ->paginate((int) $request->query('per_page', 10))
            ->withQueryString();

        return LoanResource::collection($loans);
    }

    /**
     * Record a new loan.
     *
     * The item row is locked so two laboran cannot lend the last unit at the same time.
     */
    public function store(StoreLoanRequest $request): JsonResponse
    {
        $data = $request->validated();

        $loan = DB::transaction(function () use ($data, $request) {
            $item = Item::whereKey($data['item_id'])->lockForUpdate()->firstOrFail();

            if ($item->condition === 'rusak_berat') {
                throw ValidationException::withMessages([
                    'item_id' => 'Alat berkondisi rusak berat tidak boleh dipinjam.',
                ]);
            }

            $available = $item->availableQuantity();
            if ($data['quantity'] > $available) {
                throw ValidationException::withMessages([
                    'quantity' => "Jumlah melebihi stok tersedia ({$available} unit).",
                ]);
            }

            $activeForNim = Loan::active()
                ->where('borrower_nim', $data['borrower_nim'])
                ->lockForUpdate()
                ->count();
            if ($activeForNim >= Loan::MAX_ACTIVE_PER_NIM) {
                throw ValidationException::withMessages([
                    'borrower_nim' => 'NIM ini sudah memiliki '.Loan::MAX_ACTIVE_PER_NIM.' peminjaman aktif.',
                ]);
            }

            return Loan::create([...$data, 'user_id' => $request->user()->id]);
        });

        Log::info('loan.created', [
            'user_id' => $request->user()->id,
            'action' => 'create',
            'resource' => 'loan',
            'resource_id' => $loan->id,
            'item_id' => $loan->item_id,
        ]);

        return (new LoanResource($loan->load(['item', 'user'])))
            ->additional(['message' => 'Peminjaman berhasil dicatat.'])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Mark a loan as returned. A loan can only be returned once.
     */
    public function markReturned(Request $request, Loan $loan): JsonResponse
    {
        $returned = DB::transaction(function () use ($loan) {
            $locked = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if ($locked->isReturned()) {
                return null;
            }

            $locked->update(['returned_at' => now()]);

            return $locked;
        });

        if (! $returned) {
            return response()->json(['message' => 'Peminjaman ini sudah dikembalikan.'], 409);
        }

        Log::info('loan.returned', [
            'user_id' => $request->user()->id,
            'action' => 'return',
            'resource' => 'loan',
            'resource_id' => $returned->id,
        ]);

        return (new LoanResource($returned->load(['item', 'user'])))
            ->additional(['message' => 'Alat berhasil dikembalikan.'])
            ->response();
    }
}
