<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An area that spans regions has no quarter. Its polities then carry their
 * region themselves, which is why `polities` stores `region_id` as well as
 * `area_id`.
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
        Schema::dropIfExists('areas');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->foreignId('quarter_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
        });
    }
};
