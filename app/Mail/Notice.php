<?php

namespace App\Mail;

use App\Billing\Billing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;

class Notice extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $title, public string $body, public ?string $link = null, public ?array $document = null)
    {
        $this->afterCommit();
    }

    public function build()
    {
        $this->subject($this->title)->view('notice');
        if ($this->document) {
            $this->attachData(Billing::pdf($this->document), $this->document['invoice']['number'].'.pdf', ['mime' => 'application/pdf']);
        }

        return $this;
    }
}
