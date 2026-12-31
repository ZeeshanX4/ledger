<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lets accounts nest, so a group such as "Bank Accounts" can hold the
     * real accounts under it.
     *
     * Split out from the create migration rather than declared inline:
     * the guard in MigrationOrderTest allows no foreign key to a table
     * that does not already exist, self-references included. Keeping that
     * rule absolute is worth one extra file - the exception is what would
     * eventually get abused.
     *
     * Reports lean on the nesting: a saved report can point at a group
     * and pick up accounts added to it later.
     */
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('type')
                ->constrained('accounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
