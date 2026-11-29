<?php

namespace App\Http\Requests;

use App\Models\Loan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi bentuk input. Aturan yang bergantung pada baris lain (stok tersedia,
 * batas pinjaman per NIM, kondisi alat) dicek di LoanController di dalam transaksi.
 */
class StoreLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $today = today();

        return [
            'item_id' => ['required', 'integer', 'exists:items,id'],
            'borrower_name' => ['required', 'string', 'max:100'],
            'borrower_nim' => ['required', 'string', 'max:20'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'due_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.$today->toDateString(),
                'before_or_equal:'.$today->copy()->addDays(Loan::MAX_DAYS)->toDateString(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'due_date.after_or_equal' => 'Batas kembali paling cepat hari ini.',
            'due_date.before_or_equal' => 'Batas kembali paling lambat '.Loan::MAX_DAYS.' hari dari hari ini.',
        ];
    }
}
