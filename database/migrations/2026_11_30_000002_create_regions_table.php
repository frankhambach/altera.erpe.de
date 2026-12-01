<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `color` is the region's editorial map colour as six hex digits, the form the
 * map payload and the generated stylesheets use.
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
        Schema::dropIfExists('regions');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('regions', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->foreignId('continent_id')->constrained()->restrictOnDelete();
            $table->char('color', 6)->nullable();
            $table->timestamps();
        });
    }
};
