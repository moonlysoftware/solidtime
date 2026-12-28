<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        DB::statement("CREATE INDEX {$this->concurrently()}IF NOT EXISTS time_entries_embedding_scan_index ON time_entries (updated_at)");
    }

    public function down(): void
    {
        DB::statement("DROP INDEX {$this->concurrently()}IF EXISTS time_entries_embedding_scan_index");
    }

    /**
     * CONCURRENTLY keeps the table writable while the index is built or dropped,
     * but PostgreSQL refuses it inside a transaction. The migration itself runs
     * without one ($withinTransaction); a caller can still have one open, as the
     * test suite does around every test.
     */
    private function concurrently(): string
    {
        return DB::transactionLevel() === 0 ? 'CONCURRENTLY ' : '';
    }
};
