<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateJobsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('jobTitle', 255);
            $table->bigInteger('numberOfVacancies');
            $table->integer('expRequired');
            $table->string('minQuallification', 255);
            $table->string('jobActive', 255);
            $table->text('jobDescription');
            $table->text('companyProfile');
            $table->text('rolesResponbilities');
            $table->integer('deleted')->default(0)->nullable();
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
        Schema::dropIfExists('jobs');
    }
}
