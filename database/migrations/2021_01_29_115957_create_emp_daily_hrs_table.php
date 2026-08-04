<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateEmpDailyHrsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('emp_daily_hrs', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id')->unsigned()->index()->foreign('user_id')->references('id')->on('users');
            $table->date('date')->nullable();
            $table->time('working_hrs')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('emp_daily_hrs');
    }
}
