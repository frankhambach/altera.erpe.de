<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a script is written, for nodes of the scripts dimension. `code` is the
 * in-universe script code; the real-world ISO code lives in `script_sources`.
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
        Schema::dropIfExists('script_typologies');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('script_typologies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('code', 3);
            $table->string('type', 32);
            $table->string('case', 32);
            $table->string('fitting', 32);
            $table->string('flow', 32);
            $table->string('format', 32);
            $table->string('horizontal_orientation', 32);
            $table->string('vertical_orientation', 32);
            $table->timestamps();
        });
    }
};
