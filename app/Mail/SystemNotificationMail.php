<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SystemNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $notificationTitle, public string $notificationMessage, public array $notificationData = []) {}

    public function build()
    {
        return $this->subject($this->notificationTitle)->view('emails.system-notification');
    }
}
