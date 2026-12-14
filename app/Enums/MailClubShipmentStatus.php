<?php

namespace App\Enums;

enum MailClubShipmentStatus: string
{
    case Pending = 'pending';
    case Prepared = 'prepared';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente de preparar',
            self::Prepared => 'Preparado',
            self::Shipped => 'Enviado',
            self::Delivered => 'Entregado',
            self::Cancelled => 'Cancelado',
        };
    }
}
