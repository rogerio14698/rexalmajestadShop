<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderPaid extends Mailable
{
    public function __construct(public Order $order, public bool $forAdmin = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->forAdmin ? 'Nuevo pedido pagado ' : 'Confirmación de tu pedido ').$this->order->number,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.order-paid');
    }
}
