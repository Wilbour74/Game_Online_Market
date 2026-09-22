<?php

namespace App\Enums;

enum StatusEnum: string
{
    case PAID = "paid";
    case AWAINTING_PAYMENT = "awaiting payment";
}