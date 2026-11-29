<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            // RESTRICT: alat/laboran yang punya riwayat pinjam tidak boleh terhapus.
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('borrower_name', 100);
            $table->string('borrower_nim', 20);
            $table->unsignedInteger('quantity');
            $table->date('due_date');
            // NULL = masih dipinjam; tidak ada kolom status terpisah.
            $table->timestamp('returned_at')->nullable();
            $table->timestamps();

            $table->index(['borrower_nim', 'returned_at']);
            $table->index(['item_id', 'returned_at']);
        });

        // SQLite (dipakai tes) tidak bisa menambah CHECK lewat ALTER TABLE.
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE loans ADD CONSTRAINT loans_quantity_positive CHECK (quantity >= 1)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('loans');
    }
};
