<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who borders whom, on land, at sea and on lakes. Each border has two rows, one
 * from each side, so that a polity's neighbours are found by `polity_id` alone.
 *
 * `bearing` is the direction from the polity's centre to the middle of the
 * border, in degrees clockwise from north.
 *
 * The rows are derived from `arcs` and `shapes`, and an import of the map
 * replaces them all.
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
        Schema::dropIfExists('borders');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('borders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('polity_id')->constrained()->cascadeOnDelete();
            $table->foreignId('neighbour_id')->constrained('polities')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->double('length_km');
            $table->double('bearing');

            $table->unique(['polity_id', 'neighbour_id', 'kind']);
        });
    }
};
