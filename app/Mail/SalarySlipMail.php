<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\EmailTemplate; // Assuming you have a Template model
use Exception;

class SalarySlipMail extends Mailable
{
    use Queueable, SerializesModels;

    public $user;
    public $filePath;
    public $monthYear;

    public function __construct($user, $filePath, $monthYear) 
    {
        $this->user = $user;
        $this->filePath = $filePath;
        $this->monthYear = $monthYear; 
    }

    public function build()
    {
        try {
            $emailtemplate = EmailTemplate::where('slug', 'salary-slip-mail')->where('status', 1)->first();

            if (!$emailtemplate) {
                throw new Exception('Salary slip template not found.');
            }

            $data = [
                'user_name' => $this->user->firstName,
                'month_year' => $this->monthYear,
            ];

            $placeholders = array_map(function ($key) {
                return '--' . $key . '--';
            }, array_keys($data));

            $values = array_values($data);
            $content = str_replace($placeholders, $values, $emailtemplate->template_body);

            return $this->html($content)
                        ->subject('Your Salary Slip for ' . $this->monthYear)
                        ->attach($this->filePath, [
                            'as' => 'SalarySlip.pdf',
                            'mime' => 'application/pdf',
                        ]);
        } catch (Exception $e) {
            throw $e;
        }
    }
}
