<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * Adds Metal benchmark columns.
 *
 * Replaces the old 2021_01_25_000001_geekbench_expand.php migration, which
 * reused class name GeekbenchExpand (same as 2019_03_19) and therefore
 * re-ran the model_name/description/samples alter on migrate.
 */
class GeekbenchAddMetal extends Migration
{
    private $tableName = 'geekbench';

    public function up()
    {
        $capsule = new Capsule();

        if ($capsule::schema()->hasColumn($this->tableName, 'metal_score')) {
            return;
        }

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->bigInteger('metal_score')->nullable();
            $table->bigInteger('metal_samples')->nullable();
        });

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->index('metal_score');
            $table->index('metal_samples');
        });
    }

    public function down()
    {
        $capsule = new Capsule();

        if (! $capsule::schema()->hasColumn($this->tableName, 'metal_score')) {
            return;
        }

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->dropColumn(['metal_score', 'metal_samples']);
        });
    }
}
