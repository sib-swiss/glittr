<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class AuthorsUpdated extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public array $failures)
    {
    }

    public function build()
    {
        $count = count($this->failures);

        return $this
            ->subject("Authors update finished with {$count} error(s)")
            ->markdown('emails.authors.updated', ['failures' => $this->failures]);
    }
}
