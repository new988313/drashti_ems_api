<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\EmpInOut;
use App\Models\EmpDailyHrs;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use App\Models\CronLogs;
use App\Models\EmployeeLeaves;
use App\Models\WorkingHours;

class calculateWorkingHours extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'calculate:workingHours';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Hours calculated successfully for employees';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        if (php_sapi_name() == 'cli') {
            $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        }
    
        $success = 0;
        $failed = 0;
    
        $empInOutRows = EmpInOut::whereDate('created_at', Carbon::today())
            ->where('out_time', '<>', null)
            ->orderBy('created_at', 'asc')
            ->where('is_approved', 0)
            ->get()
            ->groupBy('user_id')
            ->toArray();
    
        foreach ($empInOutRows as $user_id => $empInOutRow) {
            $totalSeconds = 0;
            $workingHoursConfig = WorkingHours::first();
            $currentDate = Carbon::now()->format('Y-m-d');
            $effectiveDate = $workingHoursConfig->effective_date ?? $currentDate;
    
            if ($currentDate < $effectiveDate) {
                $fullDayHours = $workingHoursConfig->old_full_day_hours ?? 7;
                $halfDayHours = $workingHoursConfig->old_half_day_hours ?? 5;
            } else {
                $fullDayHours = $workingHoursConfig->full_day_hours ?? 7;
                $halfDayHours = $workingHoursConfig->half_day_hours ?? 5;
            }
    
            foreach ($empInOutRow as $key => $singleInOut) {
                $inTime = strtotime($singleInOut['in_time']);
                $outTime = strtotime($singleInOut['out_time']);
                $elapsed = $outTime - $inTime;
                $totalSeconds += $elapsed;
            }
    
            $hours = floor($totalSeconds / 3600);
            $minutes = floor(($totalSeconds % 3600) / 60);
            $seconds = $totalSeconds % 60;
            $formattedTime = sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
    
            $empDailyHrs = EmpDailyHrs::create([
                'user_id' => $user_id,
                'working_hrs' => $formattedTime,
                'date' => date('Y-m-d'),
            ]);
    
            if (isset($empDailyHrs) && $empDailyHrs !== false) {
                $success++;
            } else {
                $failed++;
            }
    
            $leaveType = $hours < $halfDayHours ? 'full-leave' : ($hours < $fullDayHours ? 'half-leave' : null);
    
            if ($leaveType) {
                EmployeeLeaves::create([
                    'user_id' => $user_id,
                    'leaveType' => $leaveType,
                    'leaveTime' => false,
                ]);
            }
        }
        
        CronLogs::createLog(['crone_name' => 'calculate:workingHours', 'crone_status' => ($failed > 0) ? false : true]);

        if ($failed > 0) {
            return false;
        }
        return true;
    }
}