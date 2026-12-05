<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The outline of a polity at one resolution. Only polities that are not
 * federations have one: a federation's land is the union of its members' and is
 * computed, never stored.
 *
 * The unique index makes a repeated import replace a resolution instead of
 * adding a second copy of it. The column declares no SRID because MariaDB has no
 * syntax for one; coordinates are WGS 84 longitude and latitude.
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
        Schema::dropIfExists('geometries');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('geometries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('polity_id')->constrained()->cascadeOnDelete();
            $table->string('resolution', 16);
            $table->geometry('geometry', subtype: 'multipolygon', srid: 4326);
            $table->timestamps();

            $table->unique(['polity_id', 'resolution']);
        });
    }
};
