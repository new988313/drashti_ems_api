<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUsersTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->integer('role_id')->nullable();
            $table->string('name');
            $table->string('firstName')->nullable();
            $table->string('lastName')->nullable();
            $table->string('photo')->nullable();
            $table->enum('gender', ['male', 'female']);
            $table->date('dob')->nullable();
            $table->string('qualification')->nullable();
            $table->string('last_organization')->nullable();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('salary')->nullable();
            $table->string('mobileNo')->nullable();
            $table->string('bankName')->nullable();
            $table->string('bankAccNo')->nullable();
            $table->date('doj')->nullable();
            $table->string('location')->nullable();
            $table->string('department')->nullable();
            $table->string('designation')->nullable();
            $table->tinyInteger('user_logged')->default(0);
            $table->rememberToken();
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
        Schema::dropIfExists('users');
    }
}
