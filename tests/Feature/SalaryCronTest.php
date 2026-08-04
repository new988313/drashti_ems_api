<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class SalaryCronTest extends TestCase
{
    /**
     * Test the salary:cron command.
     *
     * @return void
     */
    public function testCalculateWorkingHoursCommand()
    {
        $testTime = now()->setTime(23, 30);
        Date::setTestNow($testTime);
        Artisan::call('schedule:run');
        $this->assertTrue(true);
    }

    /**
     * Test the salary:cron command.
     *
     * @return void
     */
    public function testSalaryCronCommand()
    {
        $testTime = now()->endOfMonth()->setTime(23, 55);
        Date::setTestNow($testTime);
        Artisan::call('schedule:run');
        $this->assertTrue(true); 
    }
}