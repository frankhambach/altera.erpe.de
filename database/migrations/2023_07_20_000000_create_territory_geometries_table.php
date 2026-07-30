<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('territory_territory_geometries');

        Schema::dropIfExists('territory_geometries');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('territory_geometries', function (Blueprint $table) {
            $table->id();
            $table->enum('resolution', ['high', 'medium', 'low']);
            $table->multiPolygon('geometry')->nullable();
            $table->morphs('territory');
            $table->timestamps();
        });

        /*Schema::create('territory_border_geometries', function (Blueprint $table) {
            $table->id();
            $table->enum('resolution', ['high', 'medium', 'low']);
            $table->multiLineString('border')->nullable();
            $table->morphs('first_territory');
            $table->morphs('second_territory');
            $table->timestamps();
        });*/
    }
};
