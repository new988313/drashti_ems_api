<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateHolidayLeavesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('holiday_leaves', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->text('date_range')->nullable(); 
            $table->string('no_of_days')->default('1');
            $table->enum('leave_type', ['festive', 'paid'])->default('festive');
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
        Schema::dropIfExists('holiday_leaves');
    }
}
 