<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The financial shadow of an operational document.
     *
     * Entries are derived, never authored: a daily sale, expense or
     * payment produces one, and editing that document tears its entry
     * down and posts a fresh one. Nothing here is hand-edited to make a
     * figure look right - if a number is wrong, the document or the
     * mapping is wrong.
     *
     * The source columns point back at whatever produced the entry, so a
     * ledger line can always be traced to the thing that caused it.
     */
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->date('entry_date');
            $table->string('description');
            $table->string('reference')->nullable();

            $table->nullableMorphs('source');

            // Set for entries typed in by hand rather than derived from a
            // document, so a rebuild knows to leave them alone.
            $table->boolean('is_manual')->default(false);

            $table->foreignId('created_by')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index('entry_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_entries');
    }
};
