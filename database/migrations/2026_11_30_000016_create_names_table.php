<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The names of everything nameable: polities, the geoscheme, taxonomy nodes.
 * `kind` distinguishes the short name, the official name and the three parts of
 * a demonym.
 *
 * `languoid_id` is the in-universe language a name is given in; null is the
 * default English name. Each entity has at most one name per kind and language.
 * `languoid_key` makes that hold for the default too, since a unique index treats
 * NULLs as distinct.
 *
 * `named` is polymorphic, so it carries no foreign key: deleting an entity does
 * not delete its names, and importers purge them explicitly.
 */
return new class extends Migration
{
    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('names');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('names', function (Blueprint $table) {
            $table->id();
            $table->string('named_type', 32);
            $table->unsignedBigInteger('named_id');
            $table->string('kind', 32);
            $table->foreignId('languoid_id')->nullable()->constrained('nodes')->cascadeOnDelete();
            $table->unsignedBigInteger('languoid_key')->storedAs('coalesce(languoid_id, 0)');
            $table->string('text');
            $table->string('romanization')->nullable();
            $table->string('ipa')->nullable();
            $table->string('grammatical_number', 16)->default('none');
            $table->timestamps();

            $table->unique(['named_type', 'named_id', 'kind', 'languoid_key']);
            $table->index(['named_type', 'kind', 'languoid_key', 'text']);
        });
    }
};
