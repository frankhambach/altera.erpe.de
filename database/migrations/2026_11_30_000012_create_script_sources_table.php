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
        Schema::dropIfExists('script_sources');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('script_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('iso_code', 4)->nullable();
            $table->string('omniglot_code')->nullable();
            $table->timestamps();
        });
    }
};
