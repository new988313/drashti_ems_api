<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Queue\ShouldQueue;
use App\Models\EmailTemplate;
use Exception;

class OtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public $otp;
    public $user;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($otp, $user)
    {
        $this->otp = $otp;
        $this->user = $user;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        try {
            $emailtemplate = EmailTemplate::where('slug', 'otp-mail')->where('status', 1)->first();

            if (!$emailtemplate) {
                throw new Exception('OTP mail template not found.');
            }

            $data = [
                'otp' => $this->otp,
                'user_name' => $this->user->firstName,
                'current_year' => date('Y'),
            ];

            $placeholders = array_map(function ($key) {
                return '--' . $key . '--';
            }, array_keys($data));

            $values = array_values($data);
            $content = str_replace($placeholders, $values, $emailtemplate->template_body);

            return $this->html($content)
                        ->subject('Your OTP Code');
        } catch (Exception $e) {
            throw $e;
        }
    }
}