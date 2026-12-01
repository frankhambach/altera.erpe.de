<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The transitive closure of `node_edges`, rebuilt from it after every taxonomy
 * import. Every node has a row for itself at depth 0; otherwise `depth` is the
 * length of the shortest path. Through a creole, a node can reach several
 * families.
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
        Schema::dropIfExists('node_ancestors');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('node_ancestors', function (Blueprint $table) {
            $table->foreignId('ancestor_id')->constrained('nodes')->cascadeOnDelete();
            $table->foreignId('descendant_id')->constrained('nodes')->cascadeOnDelete();
            $table->unsignedTinyInteger('depth');

            $table->primary(['ancestor_id', 'descendant_id']);
            $table->index(['descendant_id', 'ancestor_id']);
        });
    }
};
