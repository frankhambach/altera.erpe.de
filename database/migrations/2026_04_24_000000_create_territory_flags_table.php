<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('territory_flags');
    }

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('territory_flags', function (Blueprint $table) {
            $table->id();
            $table->enum('shape', ['barbed_shield', 'cloven_shield', 'crowtail', 'double_pennon', 'dovetail', 'fanion', 'forked_shield', 'frilled_square', 'gigged_fanion', 'hawktail', 'heater_shield', 'kitetail', 'long_rectangular', 'necked_shield', 'notched_fanion', 'pennon', 'pointed_shield', 'rounded_fanion', 'short_rectangular', 'split_fanion', 'split_oval', 'square', 'square_shield', 'swallowtail', 'tapered_fanion', 'trapezoidal', 'vertical_rectangular', 'wankel_shield']);
            $table->string('attribution');
            $table->morphs('territory');
            $table->timestamps();
        });
    }
};
