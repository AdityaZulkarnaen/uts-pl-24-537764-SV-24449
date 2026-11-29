<?php

namespace App\Models;

use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'category', 'quantity', 'condition', 'location', 'notes'])]
class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory;

    /**
     * Allowed values for the condition column.
     */
    public const CONDITIONS = ['baik', 'rusak_ringan', 'rusak_berat'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    /**
     * @return HasMany<Loan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /**
     * Load the number of units currently on loan as `active_loan_quantity`.
     *
     * @param  Builder<Item>  $query
     */
    public function scopeWithActiveLoanQuantity(Builder $query): void
    {
        $query->withSum(['loans as active_loan_quantity' => fn ($loans) => $loans->whereNull('returned_at')], 'quantity');
    }

    /**
     * Units that can still be lent out: owned quantity minus units not yet returned.
     */
    public function availableQuantity(): int
    {
        $onLoan = array_key_exists('active_loan_quantity', $this->getAttributes())
            ? (int) $this->getAttribute('active_loan_quantity')
            : (int) $this->loans()->whereNull('returned_at')->sum('quantity');

        return max(0, $this->quantity - $onLoan);
    }
}
