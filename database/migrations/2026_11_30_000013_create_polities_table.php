<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every arrangement of power on the map: independencies, mandates, federations,
 * confederations, their members and dependencies. `kind` says which.
 *
 * Members (codependencies, interdependencies, archidistricts) and dependencies
 * have a parent. A member inherits its parent's geoscheme placement; every other
 * kind places itself, so a dependency may lie in a different area and region
 * from the polity it depends on.
 *
 * `parent_key` exists because MySQL and MariaDB treat NULLs as distinct in a
 * unique index: without it, two top-level polities could share a code.
 *
 * Only row-local rules can be CHECK constraints. Whether a parent's kind may hold
 * a child of this kind, and whether an area's quarter agrees with the region,
 * span rows and are validated by the model and the importer.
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
        Schema::dropIfExists('polities');
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('polities', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('kind', 32);
            $table->foreignId('parent_id')->nullable()->constrained('polities')->restrictOnDelete();
            $table->unsignedBigInteger('parent_key')->storedAs('coalesce(parent_id, 0)');
            $table->string('code', 3);
            $table->string('capital')->nullable();
            $table->foreignId('area_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('region_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('area_km2')->nullable();
            $table->unsignedBigInteger('population')->nullable();
            $table->timestamps();

            $table->unique(['parent_key', 'code']);
        });

        // SQLite cannot add a constraint to an existing table. The model
        // validates the same rules, so the schema still works there without them.
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        $members = "'codependency', 'interdependency', 'archidistrict'";
        $topLevel = "'independency', 'mandate', 'federation', 'confederation'";
        $checks = [
            'polities_placement_complete' => '(area_id is null) = (region_id is null)',
            'polities_member_inherits_placement' => "kind not in ($members) or (parent_id is not null and area_id is null)",
            'polities_dependency_placed' => "kind <> 'dependency' or (parent_id is not null and area_id is not null)",
            'polities_top_level_placed' => "kind not in ($topLevel) or (parent_id is null and area_id is not null)",
        ];
        foreach ($checks as $name => $condition) {
            DB::statement("alter table polities add constraint $name check ($condition)");
        }
    }
};
