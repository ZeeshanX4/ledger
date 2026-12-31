<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A form filled in once and kept, so the same entry does not have to
     * be typed from scratch every month.
     *
     * The rent journal is the same six fields every time apart from the
     * date, and typing them again is where a wrong account gets picked.
     *
     * What is stored is the shape of a form rather than a posting: this
     * table never reaches the ledger. Using one opens the ordinary form
     * with the fields already filled, and the entry is made by that form
     * in the ordinary way - so validation, posting and editing all keep
     * working exactly as they do now, and a saved template can never
     * become a way to write a bad entry.
     */
    public function up(): void
    {
        Schema::create('memorised_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('kind')->index();
            $table->string('name');
            $table->text('description')->nullable();

            // The form's own fields. Kept as JSON rather than columns
            // because a journal and a payment have almost nothing in
            // common, and pinning either shape down here would mean a
            // migration every time a form gains a field.
            $table->json('payload');

            $table->timestamps();

            // Names are how these are told apart in the list, so two of
            // the same kind cannot share one.
            $table->unique(['kind', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memorised_transactions');
    }
};
