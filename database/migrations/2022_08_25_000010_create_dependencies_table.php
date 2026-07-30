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
        Schema::dropIfExists('dependencies');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('dependencies', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->string('code', 2);
            $table->string('capital')->nullable();
            $table->foreignId('country_id')
                ->constrained()
                ->onDelete('restrict');
            $table->foreignId('area_id')
                ->constrained()
                ->onDelete('restrict');
            $table->foreignId('region_id')
                ->constrained()
                ->onDelete('restrict');
            $table->timestamps();

            $table->unique(['slug']);
        });
    }
};
