<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A polity's value in a taxonomy dimension: the language it speaks, the script
 * it writes, the sect and epidoxy it follows.
 *
 * The composite foreign key makes the database check that `dimension` is the
 * node's own. The unique index allows one value per polity, dimension, role and
 * rank: one primary language per place, while a future dimension can still hold
 * several ranked values.
 *
 * `role` separates a federation's lingua franca from the primary language of a
 * place that is drawn on the map.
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
        Schema::dropIfExists('assignments');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('polity_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('node_id');
            $table->string('dimension', 32);
            $table->string('role', 32);
            $table->unsignedTinyInteger('rank')->default(1);
            $table->timestamps();

            $table->foreign(['node_id', 'dimension'])
                ->references(['id', 'dimension'])
                ->on('nodes')
                ->cascadeOnDelete();
            $table->unique(['polity_id', 'dimension', 'role', 'rank']);
            $table->index('node_id');
        });
    }
};
