<?php

namespace App\Enums;

enum StatusEnum: string
{
    case PAID = 'paid';
    case AWAITING_PAYMENT = 'awaiting payment';
    case EXPIRED = 'expired';
}
