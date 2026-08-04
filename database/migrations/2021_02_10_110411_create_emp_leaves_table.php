<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateEmpLeavesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('emp_leaves', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id')->unsigned()->index()->foreign('user_id')->references('id')->on('users');
            $table->enum('leaveType', [ 'full-leave', 'half-leave', 'sick-leave', 'early-leave' ]);
            $table->string('leaveTime')->nullable();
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
        Schema::dropIfExists('emp_leaves');
    }
}
