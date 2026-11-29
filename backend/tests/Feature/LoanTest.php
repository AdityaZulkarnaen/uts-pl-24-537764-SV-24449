<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Acceptance criteria dari docs/peminjaman/PRD.md.
 */
class LoanTest extends TestCase
{
    use RefreshDatabase;

    private const NIM = '24/111111/SV/00001';

    protected function setUp(): void
    {
        parent::setUp();

        // "Hari ini" dikunci agar aturan tanggal (AC-5) tidak bergantung jam laptop.
        $this->travelTo(Carbon::parse('2026-12-01 09:00:00'));
    }

    private function actingAsLaboran(): User
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    private function item(array $attributes = []): Item
    {
        return Item::factory()->create(['quantity' => 5, 'condition' => 'baik', ...$attributes]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Item $item, array $overrides = []): array
    {
        return [
            'item_id' => $item->id,
            'borrower_name' => 'Budi Santoso',
            'borrower_nim' => self::NIM,
            'quantity' => 1,
            'due_date' => '2026-12-04',
            ...$overrides,
        ];
    }

    public function test_loan_endpoints_require_token(): void
    {
        $loan = Loan::factory()->create();

        $this->getJson('/api/loans')->assertStatus(401);
        $this->postJson('/api/loans', $this->payload($loan->item))->assertStatus(401);
        $this->patchJson("/api/loans/{$loan->id}/return")->assertStatus(401);

        $this->assertDatabaseCount('loans', 1);
        $this->assertNull($loan->fresh()->returned_at);
    }

    // AC-1
    public function test_borrowing_creates_active_loan_and_reduces_available(): void
    {
        $user = $this->actingAsLaboran();
        $item = $this->item(['quantity' => 5]);

        $this->postJson('/api/loans', $this->payload($item, ['quantity' => 2]))
            ->assertCreated()
            ->assertJsonPath('data.item.id', $item->id)
            ->assertJsonPath('data.item.available', 3)
            ->assertJsonPath('data.borrower_nim', self::NIM)
            ->assertJsonPath('data.quantity', 2)
            ->assertJsonPath('data.due_date', '2026-12-04')
            ->assertJsonPath('data.returned_at', null)
            ->assertJsonStructure(['message', 'data' => [
                'id', 'item' => ['id', 'code', 'name', 'available'],
                'borrower_name', 'borrower_nim', 'quantity', 'due_date', 'returned_at', 'created_at',
            ]]);

        $this->assertDatabaseHas('loans', [
            'item_id' => $item->id,
            'user_id' => $user->id,
            'borrower_nim' => self::NIM,
            'quantity' => 2,
            'returned_at' => null,
        ]);

        $this->getJson("/api/items/{$item->id}")
            ->assertOk()
            ->assertJsonPath('data.quantity', 5)
            ->assertJsonPath('data.available', 3);
    }

    // AC-1 (input wajib)
    public function test_borrowing_requires_all_fields(): void
    {
        $this->actingAsLaboran();

        $this->postJson('/api/loans', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['item_id', 'borrower_name', 'borrower_nim', 'quantity', 'due_date']);

        $this->postJson('/api/loans', $this->payload($this->item(), ['item_id' => 999999, 'quantity' => 0]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['item_id', 'quantity']);

        $this->assertDatabaseCount('loans', 0);
    }

    // AC-2
    public function test_cannot_borrow_more_than_available(): void
    {
        $this->actingAsLaboran();
        $item = $this->item(['quantity' => 5]);
        Loan::factory()->for($item)->create(['quantity' => 3]);
        // Pinjaman yang sudah kembali tidak mengurangi stok.
        Loan::factory()->for($item)->returned()->create(['quantity' => 5]);

        $this->postJson('/api/loans', $this->payload($item, ['quantity' => 3]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity']);

        $this->assertDatabaseCount('loans', 2);

        $this->postJson('/api/loans', $this->payload($item, ['quantity' => 2]))
            ->assertCreated()
            ->assertJsonPath('data.item.available', 0);
    }

    // AC-3
    public function test_one_nim_can_hold_at_most_two_active_loans(): void
    {
        $this->actingAsLaboran();
        $first = Loan::factory()->create(['borrower_nim' => self::NIM]);
        Loan::factory()->create(['borrower_nim' => self::NIM]);
        // Pinjaman yang sudah kembali tidak dihitung.
        Loan::factory()->returned()->create(['borrower_nim' => self::NIM]);
        $item = $this->item(['quantity' => 10]);

        $this->postJson('/api/loans', $this->payload($item))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['borrower_nim']);

        $this->assertSame(2, Loan::where('borrower_nim', self::NIM)->whereNull('returned_at')->count());

        // NIM lain tidak terpengaruh.
        $this->postJson('/api/loans', $this->payload($item, ['borrower_nim' => '24/222222/SV/00002']))
            ->assertCreated();

        $this->patchJson("/api/loans/{$first->id}/return")->assertOk();

        $this->postJson('/api/loans', $this->payload($item))->assertCreated();
    }

    // AC-4
    public function test_heavily_damaged_item_cannot_be_borrowed(): void
    {
        $this->actingAsLaboran();
        $broken = $this->item(['condition' => 'rusak_berat', 'quantity' => 10]);

        $this->postJson('/api/loans', $this->payload($broken))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['item_id']);

        $this->assertDatabaseCount('loans', 0);

        // Rusak ringan masih boleh dipinjam.
        $this->postJson('/api/loans', $this->payload($this->item(['condition' => 'rusak_ringan'])))
            ->assertCreated();
    }

    // AC-5
    public function test_due_date_must_be_between_today_and_seven_days_ahead(): void
    {
        $this->actingAsLaboran();
        $item = $this->item(['quantity' => 10]);

        foreach (['2026-11-30', '2026-12-09'] as $i => $date) {
            $this->postJson('/api/loans', $this->payload($item, [
                'borrower_nim' => "24/00000{$i}/SV/REJECT",
                'due_date' => $date,
            ]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['due_date']);
        }

        $this->assertDatabaseCount('loans', 0);

        foreach (['2026-12-01', '2026-12-08'] as $i => $date) {
            $this->postJson('/api/loans', $this->payload($item, [
                'borrower_nim' => "24/00000{$i}/SV/ACCEPT",
                'due_date' => $date,
            ]))
                ->assertCreated()
                ->assertJsonPath('data.due_date', $date);
        }
    }

    // AC-6
    public function test_returning_a_loan_restores_available_once(): void
    {
        $this->actingAsLaboran();
        $item = $this->item(['quantity' => 5]);
        $loan = Loan::factory()->for($item)->create(['quantity' => 2]);

        $this->patchJson("/api/loans/{$loan->id}/return")
            ->assertOk()
            ->assertJsonPath('data.id', $loan->id)
            ->assertJsonPath('data.item.available', 5)
            ->assertJsonStructure(['message', 'data' => ['returned_at']]);

        $this->assertNotNull($loan->fresh()->returned_at);

        $this->patchJson("/api/loans/{$loan->id}/return")
            ->assertStatus(409)
            ->assertJsonStructure(['message']);

        $this->patchJson('/api/loans/999999/return')->assertNotFound();
    }

    // AC-7
    public function test_item_with_loan_history_cannot_be_deleted(): void
    {
        $this->actingAsLaboran();
        $item = $this->item();
        Loan::factory()->for($item)->returned()->create();

        $this->deleteJson("/api/items/{$item->id}")
            ->assertStatus(409)
            ->assertJsonStructure(['message']);

        $this->assertDatabaseHas('items', ['id' => $item->id]);
    }

    // AC-8
    public function test_can_list_active_loans_newest_first(): void
    {
        $this->actingAsLaboran();
        $older = Loan::factory()->create();
        $newer = Loan::factory()->create();
        Loan::factory()->returned()->create();

        $this->getJson('/api/loans?status=active')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('data.0.returned_at', null)
            ->assertJsonPath('data.1.returned_at', null)
            ->assertJsonStructure(['data', 'links', 'meta']);

        $this->getJson('/api/loans')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->getJson('/api/loans?status=semua')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }
}
