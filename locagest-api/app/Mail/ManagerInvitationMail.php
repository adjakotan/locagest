<?php

namespace App\Mail;

use App\Models\ManagerInvitation;
use App\Services\ManagerService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** F06 : invitation d'un gestionnaire. */
class ManagerInvitationMail extends Mailable
{
    use Queueable;

    public function __construct(public ManagerInvitation $invitation, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Invitation à gérer un bien sur LocaGest');
    }

    public function content(): Content
    {
        $owner = $this->invitation->owner;

        return new Content(markdown: 'mail.manager-invitation', with: [
            'name' => $this->invitation->name,
            'owner' => $owner->company_name ?: $owner->name,
            'property' => $this->invitation->property->name,
            'permissions' => app(ManagerService::class)->describe($this->invitation->permissions()),
            'url' => $this->url,
        ]);
    }
}
