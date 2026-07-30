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
        Schema::dropIfExists('cultures');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('cultures', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->integer('area')->unsigned()->nullable();
            $table->integer('population')->unsigned()->nullable();
            $table->morphs('state');
            $table->timestamps();

            $table->unique(['slug']);
        });
    }
};
