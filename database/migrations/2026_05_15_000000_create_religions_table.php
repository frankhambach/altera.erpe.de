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
        Schema::table('cultures', function (Blueprint $table) {
            $table->dropForeign(['sect_id']);
            $table->dropColumn('sect_id');
        });

        Schema::dropIfExists('sects');

        Schema::dropIfExists('religions');
    }

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('religions', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('sects', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->string('name');
            $table->foreignId('religion_id')
                ->constrained()
                ->onDelete('restrict');
            $table->timestamps();
        });

        Schema::table('cultures', function (Blueprint $table) {
            $table->foreignId('sect_id')
                ->nullable()
                ->after('state_id')
                ->constrained()
                ->onDelete('set null');
        });
    }
};
