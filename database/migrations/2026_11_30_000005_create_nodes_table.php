<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One table for the nodes of every taxonomy: languages, scripts, religions,
 * epidoxies.
 *
 * `level` is what a node is (a language, or a group of languages) and is set by
 * the importer. `kind` is where it sits in the graph (family, genus, dialect,
 * creole...), derived from `level` and the edges by the graph rebuild and never
 * written anywhere else.
 *
 * The unique index on (`id`, `dimension`) exists to be the target of the
 * composite foreign key in `assignments`, which is what guarantees that an
 * assignment's dimension matches its node's.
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
        Schema::dropIfExists('nodes');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('nodes', function (Blueprint $table) {
            $table->id();
            $table->string('dimension', 32);
            $table->string('slug');
            $table->string('level', 32);
            $table->string('kind', 32)->nullable();
            $table->timestamps();

            $table->unique(['dimension', 'slug']);
            $table->unique(['id', 'dimension']);
            $table->index(['dimension', 'kind']);
        });
    }
};
