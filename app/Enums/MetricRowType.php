<?php

namespace App\Enums;

enum MetricRowType: string
{
    case Detail = 'detail';
    case Subtotal = 'subtotal';
    case GrandTotal = 'grand_total';
}
