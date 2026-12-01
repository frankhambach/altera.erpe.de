<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A polity's flag. The image itself is written to `flags/<slug>.svg` on the
 * public disk; the row records its shape and who drew it.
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
        Schema::dropIfExists('flags');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('flags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('polity_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('shape', 32);
            $table->string('attribution');
            $table->timestamps();
        });
    }
};
