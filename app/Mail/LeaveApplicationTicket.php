<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\EmailTemplate;
use Exception;

class LeaveApplicationTicket extends Mailable
{
    use Queueable, SerializesModels;

    public $details;
  
    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($details)
    {
        $this->details = $details;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        try {
            $emailtemplate = EmailTemplate::where('slug', 'leave-application-mail')->where('status', 1)->first();

            if (!$emailtemplate) {
                throw new Exception('Leave application template not found.');
            }

            $data = [
                'leaveMessage' => $this->details['leaveMessage'],
                'leaveType' => $this->details['leaveType'],
                'userName' => $this->details['userName'],
                'dateRange' => $this->details['dateRange'],
                'noOfDays' => $this->details['noOfDays'],
            ];

            $placeholders = array_map(function ($key) {
                return '--' . $key . '--';
            }, array_keys($data));

            $values = array_values($data);
            $content = str_replace($placeholders, $values, $emailtemplate->template_body);

            return $this->html($content)
                        ->subject('Leave Application Details');
        } catch (Exception $e) {
            throw $e;
        }
    }
}
