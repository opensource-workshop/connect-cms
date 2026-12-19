<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCounterAccessStatistics extends Migration
{
    public function up()
    {
        Schema::create('counter_investigations', function (Blueprint $table) {
            $table->unsignedBigInteger('counter_id')->primary();
            $table->uuid('run_id');
            $table->dateTime('started_at');
            $table->dateTime('ends_at');
            $table->unsignedInteger('user_agent_count')->default(0);
            $table->unsignedBigInteger('unavailable_count')->default(0);
        });

        Schema::create('counter_investigation_user_agents', function (Blueprint $table) {
            $table->unsignedBigInteger('counter_id');
            $table->char('fingerprint', 64);
            $table->string('user_agent', 512);
            $table->unsignedBigInteger('access_count');
            $table->primary(['counter_id', 'fingerprint']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('counter_investigation_user_agents');
        Schema::dropIfExists('counter_investigations');
    }
}
