<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The chart of accounts.
     *
     * The self-referencing parent_id that lets accounts nest is added by
     * the migration straight after this one, so that no migration ever
     * declares a foreign key to a table it is in the middle of creating.
     */
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('type');

            // Money physically sits here, so it can be picked as "which
            // account did this move through" and gets a statement view.
            $table->boolean('is_bank')->default(false);

            // Groups are headings: real postings never land on them.
            $table->boolean('is_group')->default(false);

            $table->string('description')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index('type');
            $table->index(['type', 'code']);
            $table->index('is_bank');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
