<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * Adds Geekbench AI Neural Engine (Quantized) score columns.
 */
class GeekbenchAddAi extends Migration
{
    private $tableName = 'geekbench';

    public function up()
    {
        $capsule = new Capsule();

        if ($capsule::schema()->hasColumn($this->tableName, 'ai_score')) {
            return;
        }

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->bigInteger('ai_score')->nullable();
            $table->integer('ai_samples')->nullable();
        });

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->index('ai_score');
            $table->index('ai_samples');
        });
    }

    public function down()
    {
        $capsule = new Capsule();

        if (! $capsule::schema()->hasColumn($this->tableName, 'ai_score')) {
            return;
        }

        $capsule::schema()->table($this->tableName, function (Blueprint $table) {
            $table->dropColumn(['ai_score', 'ai_samples']);
        });
    }
}
