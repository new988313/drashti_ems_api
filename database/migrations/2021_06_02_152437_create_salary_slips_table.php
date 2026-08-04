<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSalarySlipsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('salary_slips', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id')->unsigned()->index()->foreign('user_id')->references('id')->on('users');
            $table->string('BasicSalary')->nullable();
            $table->string('DA')->nullable();
            $table->string('HRA')->nullable();
            $table->string('CA')->nullable();
            $table->string('Tax')->nullable();
            $table->string('netSalary')->nullable();
            $table->string('MonthYear')->nullable();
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
        Schema::dropIfExists('salary_slips');
    }
}
