<?php

namespace App\Console\Commands;

use App\Http\Controllers\UserController;
use App\Models\CronLogs;
use App\Models\EmployeeLeaves;
use App\Models\LeaveTicket;
use App\Models\SalarySlip;
use App\Models\LeaveBalance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;
use App\Models\Designation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SalaryCron extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'salary:cron';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate salary slips for all users';

    /**
     * User model instance.
     *
     * @var \App\Models\User
     */
    protected $user;

    /**
     * CronLogs model instance.
     *
     * @var \App\Models\CronLogs
     */
    protected $cronLogs;

    /**
     * Create a new command instance.
     *
     * @param \App\Models\User $user
     * @param \App\Models\CronLogs $cronLogs
     * @return void
     */

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        // Prevent timeouts/memory issues for long-running cron
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');
        @ini_set('memory_limit', '512M');
        @ignore_user_abort(true);
        DB::disableQueryLog();

        if (php_sapi_name() == 'cli') {
            $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        }

        try {
            $this->info('Starting salary cron job...');
            
            $currentDate = Carbon::now();
            $month = $currentDate->format('m');
            $year = $currentDate->format('Y');
            $lastDayOfMonth = Carbon::createFromDate($year, $month)->endOfMonth();

            $this->info("Processing for month: $month, year: $year");


            $existingSlips = SalarySlip::where('MonthYear', $currentDate->format('m-Y'))->count();
            if ($existingSlips > 0) {
                $this->info("Salary slips already exist for $month-$year. Skipping generation.");
                return self::SUCCESS;
            }

            $this->info('Fetching attendance data...');
            
            try {
                $empInOutController = app(\App\Http\Controllers\EmpInOutContoller::class);
                $monthlyReportResponse = $empInOutController->getAllUserMonthlyReport($month, $year);
                $monthlyReportData = $monthlyReportResponse->getData();
                $records = isset($monthlyReportData->data) ? $monthlyReportData->data : [];
                
                $this->info("Found " . count($records) . " attendance records");
            } catch (\Exception $e) {
                $this->error("Error fetching attendance data: " . $e->getMessage());
                \Log::error("Salary Cron - Attendance data error: " . $e->getMessage());
                return self::FAILURE;
            }

            $userRecords = [];
            foreach ($records as $record) {
                $userRecords[$record->user_id][] = $record;
            }

            $this->info('Fetching users...');
            
            try {
                $users = User::where(function ($query) use ($month, $year) {
                    $query->where('user_logged', 1)
                          ->orWhere(function ($subQuery) use ($month, $year) {
                              $subQuery->whereMonth('deactivated_at', $month)
                                       ->whereYear('deactivated_at', $year);
                          });
                })->get();
                
                $this->info("Found " . $users->count() . " users to process");
                
                if ($users->isEmpty()) {
                    $this->error("No users found to process!");
                    return self::FAILURE;
                }
            } catch (\Exception $e) {
                $this->error("Error fetching users: " . $e->getMessage());
                \Log::error("Salary Cron - User fetch error: " . $e->getMessage());
                return self::FAILURE;
            }

            $userIds = [];
            $workingHoursConfig = \App\Models\WorkingHours::first();
            $expiryMonths = $workingHoursConfig ? $workingHoursConfig->getCarryForwardExpiryMonths() : 3;
            
            $this->info('Processing salary calculations...');
            
            foreach ($users as $user) {
                try {
                    $this->info("Processing user: {$user->firstName} {$user->lastName} (ID: {$user->id})");
                    
                    $records = isset($userRecords[$user->id]) ? $userRecords[$user->id] : [];
                    $statusCounts = [
                        'Present' => 0,
                        'Absent' => 0,
                        'Half day' => 0,
                        'Left Early' => 0,
                        'Comes Late' => 0,
                        'Week Off' => 0,
                        'Holiday' => 0,
                    ];
                    $totalPaidLeaveDays = 0;
                    $presentDays = 0;
                    
                    foreach ($records as $rec) {
                        $status = $rec->status;
                        if (isset($statusCounts[$status])) {
                            $statusCounts[$status]++;
                        }
                        $date = isset($rec->date) ? $rec->date : null;
                        $dayOfWeek = $date ? Carbon::createFromFormat('d-m-Y', $date)->format('l') : null;
                        $isWeekend = ($dayOfWeek === 'Saturday' || $dayOfWeek === 'Sunday');
                        $isHoliday = false;
                        if ($date) {
                            $holidayDate = Carbon::createFromFormat('d-m-Y', $date)->format('Y-m-d');
                            $isHoliday = \App\Models\HolidayLeaves::where('date', $holidayDate)->exists();
                        }
                        if (!$isWeekend && !$isHoliday) {
                            if ($status === 'Absent') {
                                if ($dayOfWeek === 'Monday' || $dayOfWeek === 'Friday') {
                                    $totalPaidLeaveDays += 1.5;
                                } else {
                                    $totalPaidLeaveDays += 1;
                                }
                            } elseif ($status === 'Half day') {
                                $totalPaidLeaveDays += 0.5;
                            } elseif ($status === 'Left Early') {
                                if ($dayOfWeek === 'Monday' || $dayOfWeek === 'Friday') {
                                    $totalPaidLeaveDays += 1.5;
                                } else {
                                    $totalPaidLeaveDays += 1;
                                }
                            }
                        }
                        if ($status === 'Present') {
                            $presentDays += 1;
                        } else if ($status === 'Half day') {
                            $presentDays += 0.5;
                        }
                    }
                    $totalWorkingDays = $statusCounts['Present'] + $statusCounts['Absent'] + $statusCounts['Half day'] + $statusCounts['Left Early'] + $statusCounts['Comes Late'];

                    $this->info("User {$user->id}: Present days: $presentDays, Total working days: $totalWorkingDays, Paid leave days: $totalPaidLeaveDays");

                    // --- CARRY FORWARD LOGIC WITH EXPIRY STARTS HERE ---
                    $leaveBalance = LeaveBalance::where('user_id', $user->id)
                        ->where('month', $month)
                        ->where('year', $year)
                        ->first();

                    if (!$leaveBalance) {
                        $prev = Carbon::create($year, $month, 1)->subMonth();
                        $prevBalance = LeaveBalance::where('user_id', $user->id)
                            ->where('month', $prev->month)
                            ->where('year', $prev->year)
                            ->first();

                        $carryForwardDetails = [];
                        if ($prevBalance && $prevBalance->carry_forward_details) {
                            $details = json_decode($prevBalance->carry_forward_details, true);
                            $carryForwardDetails = array_filter($details, function($item) use ($month, $year, $expiryMonths) {
                                $earned = Carbon::create($item['year'], $item['month'], 1);
                                $current = Carbon::create($year, $month, 1);
                                return $earned->diffInMonths($current) < $expiryMonths;
                            });
                        }

                        if ($prevBalance) {
                            $unused = $prevBalance->paid_leave_allowed - $prevBalance->paid_leave_used;
                            if ($unused > 0) {
                                $carryForwardDetails[] = [
                                    'month' => $prev->month,
                                    'year' => $prev->year,
                                    'count' => $unused
                                ];
                            }
                        }

                        $carryForward = array_sum(array_column($carryForwardDetails, 'count'));

                        $designation = Designation::find($user->designation_id);
                        $paidLeaveAllowed = $designation ? $designation->paid_leave_allowed : 0;

                        $leaveBalance = LeaveBalance::create([
                            'user_id' => $user->id,
                            'month' => $month,
                            'year' => $year,
                            'paid_leave_allowed' => $paidLeaveAllowed,
                            'paid_leave_used' => 0,
                            'carry_forward' => $carryForward,
                            'carry_forward_details' => json_encode(array_values($carryForwardDetails)),
                        ]);
                    } else {
                        $paidLeaveAllowed = $leaveBalance->paid_leave_allowed;
                        $carryForward = $leaveBalance->carry_forward;
                    }

                    $leaveBalance->paid_leave_used = $totalPaidLeaveDays;
                    $leaveBalance->save();
                    // --- CARRY FORWARD LOGIC WITH EXPIRY ENDS HERE ---

                    $finalLeaves = max(0, $totalPaidLeaveDays - ($paidLeaveAllowed + $carryForward));
                    $totalAttendedDays = $presentDays;
                    $salary = $user->salary;
                    
                    $this->info("User {$user->id}: Salary: $salary, Final leaves: $finalLeaves");
                    
                    if ($salary != null && $totalWorkingDays > 0) {
                        $perDaySalary = $salary / $totalWorkingDays;
                        $payableSalary = $salary - ($perDaySalary * $finalLeaves);
                        
                        // Ensure payable salary doesn't go below 0
                        $payableSalary = max(0, $payableSalary);
                        
                        $basic = $payableSalary * 50 / 100;
                        $da = $basic * 30 / 100;
                        $hra = ($basic + $da) * 40 / 100;
                        $ca = $basic * 18 / 100;
                        $tax = ($salary <= 5999) ? 0 : 200;
                        $grossSalary = $basic + $da + $hra + $ca;
                        $netSalary = $grossSalary - $tax;

                        // Ensure net salary doesn't go below 0
                        $netSalary = max(0, $netSalary);

                        if ($totalAttendedDays == 0) {
                            $grossSalary = 0;
                            $netSalary = 0;
                        }

                        $date = $currentDate->format('m-Y');

                        $this->info("Creating salary slip for user {$user->id} with net salary: $netSalary");

                        $slip = SalarySlip::create([
                            'user_id' => $user->id,
                            'BasicSalary' => (int) round($basic, 0),
                            'DA' => (int) round($da, 0),
                            'HRA' => (int) round($hra, 0),
                            'CA' => (int) round($ca, 0),
                            'Tax' => (int) round($tax, 0),
                            'netSalary' => (int) round($netSalary, 0),
                            'MonthYear' => $date,
                        ]);
                        
                        if ($slip) {
                            $userIds[] = $user->id;
                            $this->info("Salary slip created successfully for user {$user->id}");
                        } else {
                            $this->error("Failed to create salary slip for user {$user->id}");
                        }
                    } else {
                        $this->warn("Skipping user {$user->id}: Salary is null or total working days is 0");
                    }
                } catch (\Exception $e) {
                    $this->error("Error processing user {$user->id}: " . $e->getMessage());
                    \Log::error("Salary Cron - User processing error for user {$user->id}: " . $e->getMessage());
                    continue; 
                }
            }

            $this->info("Successfully created " . count($userIds) . " salary slips");

            Cache::put('salary_cron_user_ids', $userIds, 3600);
            CronLogs::createLog(['crone_name' => 'salary:cron', 'crone_status' => 1]);

            $this->info('Generating PDF files...');
            
            $userController = App::make(UserController::class);
            foreach ($userIds as $userId) {
                try {
                    $this->info("Generating PDF for user: $userId");
                    $userController->generatePdfSalary($userId);
                } catch (\Exception $e) {
                    $this->error("Error generating PDF for user $userId: " . $e->getMessage());
                    \Log::error("Salary Cron - PDF generation error for user $userId: " . $e->getMessage());
                }
            }

            $this->info('Salary cron job completed successfully!');
            return self::SUCCESS;
        } catch (\Exception $e) {
            $this->error("Salary cron job failed: " . $e->getMessage());
            \Log::error("Salary Cron - General error: " . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            CronLogs::createLog(['crone_name' => 'salary:cron', 'crone_status' => 0]);
            return self::FAILURE;
        }
    }
}
