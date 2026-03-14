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
        Schema::dropIfExists('unitary_states');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('unitary_states', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->enum('type', ['independency', 'mandate']);
            $table->timestamps();

            $table->unique(['slug']);
        });
    }
};
