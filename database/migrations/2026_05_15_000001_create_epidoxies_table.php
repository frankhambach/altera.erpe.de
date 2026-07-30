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
            $table->dropForeign(['epidoxy_id']);
            $table->dropColumn('epidoxy_id');
        });

        Schema::dropIfExists('epidoxies');
    }

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('epidoxies', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->string('name');
            $table->timestamps();
        });

        Schema::table('cultures', function (Blueprint $table) {
            $table->foreignId('epidoxy_id')
                ->nullable()
                ->after('state_id')
                ->constrained()
                ->onDelete('set null');
        });
    }
};
