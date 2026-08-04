<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateNotificationIconsTable extends Migration
{
    public function up()
    {
        Schema::create('notification_icons', function (Blueprint $table) {
            $table->id();
            $table->string('label')->unique();
            $table->string('icon_key');
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('notification_icons');
    }
}
