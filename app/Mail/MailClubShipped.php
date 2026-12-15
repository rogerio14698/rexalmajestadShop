<?php

namespace App\Mail;

use App\Models\MailClubShipment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class MailClubShipped extends Mailable
{
    public function __construct(public MailClubShipment $shipment) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Tu carta del Mail Club ya ha salido');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.mailclub-shipped', with: [
            'edition' => $this->shipment->edition?->periodLabel(),
            'trackingNumber' => $this->shipment->tracking_number,
            'carrier' => $this->shipment->carrier,
        ]);
    }
}
