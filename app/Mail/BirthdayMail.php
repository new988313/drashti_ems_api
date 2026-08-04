<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\EmailTemplate; // Assuming you have a Template model
use Exception;

class BirthdayMail extends Mailable
{
    use Queueable, SerializesModels;

    public $user; // User having a birthday

    public function __construct($user)
    {
        $this->user = $user;
    }

    public function build()
    {
        try {
            $emailtemplate = EmailTemplate::where('slug', 'birthday-mail')->where('status', 1)->first();

            if (!$emailtemplate) {
                throw new Exception('Birthday email template not found.');
            }

            $data = [
                'firstName' => $this->user->firstName,
                'current_year' => date('Y'), 
            ];

            $placeholders = array_map(function ($key) {
                return '--' . $key . '--';
            }, array_keys($data));

            $values = array_values($data);
            $content = str_replace($placeholders, $values, $emailtemplate->template_body);

            return $this->html($content)
                        ->subject('Happy Birthday!')
                        ->with($data);
        } catch (Exception $e) {
            throw $e;
        }
    }
}