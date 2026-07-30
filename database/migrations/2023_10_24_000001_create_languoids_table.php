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
        Schema::table('cultures', function (Blueprint $table) {
            $table->dropForeign(['languoid_id']);
            $table->dropColumn('languoid_id');
        });

        Schema::dropIfExists('languoids_languoids');

        Schema::dropIfExists('languoid_sources');

        Schema::dropIfExists('languoids');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('languoids', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->string('name');
            $table->enum('type', ['branch', 'creole', 'dialect', 'family', 'genus', 'lect']);
            $table->foreignId('family_languoid_id')
                ->nullable()
                ->constrained('languoids')
                ->onDelete('set null');
            $table->foreignId('genus_languoid_id')
                ->nullable()
                ->constrained('languoids')
                ->onDelete('set null');
            $table->timestamps();

            $table->unique(['slug']);
        });

        Schema::create('languoid_representations', function (Blueprint $table) {
            $table->id();
            $table->binary('color', 3)->nullable();
            $table->text('narrative')->nullable();
            $table->foreignId('languoid_id')
                ->constrained()
                ->onDelete('cascade');
            $table->timestamps();
        });

        Schema::create('languoid_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('notes')->nullable();
            $table->enum('status', ['unknown', 'safe', 'vulnerable', 'endangered', 'resurging', 'revivable', 'extinct']);
            $table->string('glottolog_code')->nullable();
            $table->string('iso_code', 3)->nullable();
            $table->string('linguasphere_code')->nullable();
            $table->bigInteger('wikidata_id')->nullable();
            $table->foreignId('languoid_id')
                ->constrained()
                ->onDelete('cascade');
            $table->timestamps();
        });

        Schema::create('languoids_languoids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_languoid_id')
                ->references('id')
                ->on('languoids')
                ->onDelete('cascade');
            $table->foreignId('child_languoid_id')
                ->references('id')
                ->on('languoids')
                ->onDelete('cascade');
        });

        Schema::table('cultures', function (Blueprint $table) {
            $table->foreignId('languoid_id')
                ->nullable()
                ->after('script_id')
                ->constrained()
                ->onDelete('set null');
        });
    }
};
