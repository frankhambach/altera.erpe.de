<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The world as a topology: every stretch of border or shore is stored once, as
 * an arc, and an outline is a list of arcs.
 *
 * An arc's `id` is its position in the source file plus one, so that a minus
 * sign can say that a shape follows the arc backwards. The four columns hold
 * the same arc in four precisions, with the same end points, as pairs of
 * longitude and latitude: signed little-endian 32-bit integers in millionths of
 * a degree. They are `mediumblob` because the longest arcs nearly fill the
 * 64 KB of a `blob`.
 *
 * A shape belongs to a polity (its land, its waters) or, if it is a zone, to a
 * node. `polygons` lists, per polygon, a bounding box and the rings of arc ids;
 * it is null for a point, which has no area either. A shape that crosses 180°
 * has its `west` east of its `east`.
 *
 * The arcs carry no foreign key to the shapes that use them, since `polygons`
 * is JSON. An import therefore replaces both tables as a whole.
 */
return new class extends Migration
{
    /**
     * Reverse the migrations. The geometries themselves are not restored.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('shapes');
        Schema::dropIfExists('arcs');

        Schema::create('geometries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('polity_id')->constrained()->cascadeOnDelete();
            $table->string('resolution', 16);
            $table->geometry('geometry', subtype: 'multipolygon', srid: 4326);
            $table->timestamps();

            $table->unique(['polity_id', 'resolution']);
        });
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::dropIfExists('geometries');

        Schema::create('arcs', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->rawColumn('low', 'mediumblob');
            $table->rawColumn('medium', 'mediumblob');
            $table->rawColumn('high', 'mediumblob');
            $table->rawColumn('full', 'mediumblob');
        });

        Schema::create('shapes', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->foreignId('polity_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('node_id')->nullable()->constrained()->cascadeOnDelete();
            $table->json('polygons')->nullable();
            $table->double('area_km2')->nullable();
            $table->double('centre_lon');
            $table->double('centre_lat');
            $table->double('west');
            $table->double('south');
            $table->double('east');
            $table->double('north');

            $table->unique(['polity_id', 'kind']);
            $table->unique(['node_id', 'kind']);
        });

        // SQLite cannot add a constraint to an existing table. The model
        // validates the same rule, so the schema still works there without it.
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement("alter table shapes add constraint shapes_owner_fits_kind check (
            (kind = 'zone') = (node_id is not null) and (kind <> 'zone') = (polity_id is not null)
        )");
    }
};
