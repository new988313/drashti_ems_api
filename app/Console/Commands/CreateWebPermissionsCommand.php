<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;

class CreateWebPermissionsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'command:create-permission-web';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {

        $ExtraPermission = [

             'Profile.Show',

             'Dashboard.Timeshow',
             'Dashboard.Birthday',
             'Dashboard.Upcomingevent',

             'Permission.Add',
             'Permission.Show',
             'Permission.Edit',
             'Permission.Delete',

             'Role.Add',
             'Role.Show',
             'Role.Edit',
             'Role.Delete',

             'Users.Add',
             'Users.Show',
             'Users.Edit',
             'Users.Delete',
             'Users.Status',

             'Holidays.Add',
             'Holidays.Show',
             'Holidays.Edit',
             'Holidays.Delete',

             'Upcomingevent.Add',
             'Upcomingevent.Show',
             'Upcomingevent.Edit',
             'Upcomingevent.Delete',

             'Leaveticket.Add',
             'Leaveticket.Show',
             'Leaveticket.Edit',
             'Leaveticket.Delete',
             'Leaveticket.Approve',
             'Leaveticket.Declined',
             'Leaveticket.Cancel',
             'Leaveticket.Viewdetails',

             'Job.Add',
             'Job.Show',
             'Job.Edit',
             'Job.Delete',

             'Qualification.Add',
             'Qualification.Show',
             'Qualification.Edit',
             'Qualification.Delete',

             'Experience.Add',
             'Experience.Show',
             'Experience.Edit',
             'Experience.Delete',

             'Time.Add',
             'Timeentry.Show',
             'Timeentry.Approve',
             'Timeentry.Reject',

             'Documentslist.Show',

             'Offerletter.Add',
             'Offerletter.Show',
             'Offerletter.View',
             'Offerletter.Download',
             'Offerletter.Delete',

             'Salaryslip.Show',
             'Salaryslip.View',
             'Salaryslip.Download',
             'Salaryslip.Delete',

             'Relievingletter.Add',
             'Relievingletter.Show',
             'Relievingletter.Approve',
             'Relievingletter.Reject',
             'Relievingletter.View',
             'Relievingletter.Download',
             'Relievingletter.Delete',

             'Template.Add',
             'Template.Show', 
             'Template.Edit',
             'Template.Delete',
             'Template.Status',

             'Cron.Show', 
             'Cron.Dailycron',
             'Cron.Salarycron',
             'Cron.Delete',
              
        ]; 
        foreach ($ExtraPermission as $route) {
            if ($route != '') {
                $permission = Permission::where('name', $route)->first();

                if (is_null($permission)) {
                    permission::create(['name' => $route]);
                }
            }
        }

        $this->info('Permission api routes added successfully.');
    }
}
