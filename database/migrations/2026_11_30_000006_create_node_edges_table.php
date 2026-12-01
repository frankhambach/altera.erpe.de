<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The taxonomy graph. It is a DAG, not a tree: a creole has several parents.
 * This is the source of truth; `node_ancestors` is derived from it.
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
        Schema::dropIfExists('node_edges');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('node_edges', function (Blueprint $table) {
            $table->foreignId('parent_id')->constrained('nodes')->cascadeOnDelete();
            $table->foreignId('child_id')->constrained('nodes')->cascadeOnDelete();

            $table->primary(['parent_id', 'child_id']);
            $table->index('child_id');
        });
    }
};
