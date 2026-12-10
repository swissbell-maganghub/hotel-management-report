<?php

namespace App\Enums;

enum UploadBatchStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case PartialFailed = 'partial_failed';
    case Failed = 'failed';
}
