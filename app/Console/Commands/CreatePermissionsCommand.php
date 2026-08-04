<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use App\Models\User;
use Spatie\Permission\Models\Role;

class CreatePermissionsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'command:create-permission';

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

             'Dashboard.timeshow',
             'Dashboard.birthday',
             'Dashboard.upcomingevent',

             'Permission.add',
             'Permission.show',
             'Permission.edit',
             'Permission.delete',

             'Role.add',
             'Role.show',
             'Role.edit',
             'Role.delete',

             'Users.add',
             'Users.show',
             'Users.edit',
             'Users.delete',
             'Users.status',

             'Holidays.add',
             'Holidays.show',
             'Holidays.edit',
             'Holidays.delete',

             'Upcomingevent.add',
             'Upcomingevent.show',
             'Upcomingevent.edit',
             'Upcomingevent.delete',

             'Leaveticket.add',
             'Leaveticket.show',
             'Leaveticket.edit',
             'Leaveticket.delete',
             'Leaveticket.approve',
             'Leaveticket.declined',
             'Leaveticket.cancel',
             'Leaveticket.viewdetails',

             'Job.add',
             'Job.show',
             'Job.edit',
             'Job.delete',

             'Qualification.add',
             'Qualification.show',
             'Qualification.edit',
             'Qualification.delete',

             'Experience.add',
             'Experience.show',
             'Experience.edit',
             'Experience.delete',

             'Timeentry.add',
             'Timeentry.show',
             'Timeentry.approve',
             'Timeentry.reject',

             'Documentslist.Show',

             'Offerletter.add',
             'Offerletter.show',
             'Offerletter.view',
             'Offerletter.download',
             'Offerletter.delete',

             'Salaryslip.show',
             'Salaryslip.view',
             'Salaryslip.download',
             'Salaryslip.delete',

             'Relievingletter.add',
             'Relievingletter.show',
             'Relievingletter.approve',
             'Relievingletter.reject',
             'Relievingletter.view',
             'Relievingletter.download',
             'Relievingletter.delete',

             'Template.add',
             'Template.Show', 
             'Template.edit',
             'Template.delete',
             'Template.status',

             'Cron.show',
             'Cron.dailycron',
             'Cron.salarycron',
              
        ]; 

        $user = User::find(7);
        $role = Role::findByName('Super Admin');

        foreach ($ExtraPermission as $route) {
            $permission = Permission::where('name', $route)->first();

            if (!is_null($permission)) {
                $role->givePermissionTo($permission);
                $user->assignRole($role);
            }
        }

        // Assign the role ID to user 7 in the users table
        $user->roles()->sync([$role->id]);

        $this->info('Permissions and role assigned successfully to user_id 7.');
    }
}
