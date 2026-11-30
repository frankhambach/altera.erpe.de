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
        Schema::dropIfExists('languoid_sources');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('languoid_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 32);
            $table->char('glottolog_code', 8)->nullable();
            $table->char('iso_code', 3)->nullable();
            $table->string('linguasphere_code')->nullable();
            $table->timestamps();
        });
    }
};
