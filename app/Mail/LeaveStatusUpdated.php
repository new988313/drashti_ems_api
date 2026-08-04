<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\LeaveTicket;
use App\Models\EmailTemplate;
use Exception;

class LeaveStatusUpdated extends Mailable
{
    use Queueable, SerializesModels;
    
    public $details;
  
    /**
     * Create a new message instance.
     *
     * @param array $details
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
            $emailtemplate = EmailTemplate::where('slug', 'leave-status-mail')->where('status', 1)->first();

            if (!$emailtemplate) {
                throw new Exception('Leave status update template not found.');
            }

            $data = [
                'userName' => $this->details['userName'],
                'leaveStatus' => $this->details['leaveStatus'],
                'noOfDays' => $this->details['noOfDays'],
                'leaveType' => $this->details['leaveType'],
                'dateRange' => $this->details['dateRange'],
            ];

            // Conditionally add the reason based on leave status
            if ($this->details['leaveStatus'] == 'Declined') {
                $data['reason'] = $this->details['cancel_reason'];
            } elseif ($this->details['leaveStatus'] == 'Cancelled') {
                $data['reason'] = $this->details['c_reason'];
            } else {
                $data['reason'] = 'NA';
            }

            $placeholders = array_map(function ($key) {
                return '--' . $key . '--';
            }, array_keys($data));

            $values = array_values($data);
            $content = str_replace($placeholders, $values, $emailtemplate->template_body);

            return $this->html($content)
                        ->subject('Leave Status Updated')
                        ->with($data);
        } catch (Exception $e) {
            throw $e;
        }
    }
}