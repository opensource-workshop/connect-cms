<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCounterAccessExclusions extends Migration
{
    public function up()
    {
        Schema::table('counter_counts', function (Blueprint $table) {
            $table->integer('excluded_count')->nullable();
        });
    }

    public function down()
    {
        Schema::table('counter_counts', function (Blueprint $table) {
            $table->dropColumn('excluded_count');
        });
    }
}
