<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateLeaveTicketsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('leave_tickets', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id')->unsigned()->index()->foreign('user_id')->references('id')->on('users');
            $table->enum('leaveType', ['Loss Of Pay', 'Casual Leave']);
            $table->string('ticket_mesasge', 255);
            $table->longText('date_range')->nullable();
            $table->enum('firstleavetype', ['first-half', 'second-half']);
            $table->enum('secondleavetype', ['first-half', 'second-half']);
            $table->string('no_of_days', 255)->default('1');
            $table->enum('status', ['Pending', 'Approved', 'Declined', 'Cancelled'])->default('Pending');
            $table->string('cancel_reason', 255)->nullable();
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
        Schema::dropIfExists('leave_tickets');
    }
}
