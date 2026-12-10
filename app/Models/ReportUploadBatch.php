<?php

namespace App\Models;

use App\Enums\UploadBatchStatus;
use Database\Factories\ReportUploadBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReportUploadBatch extends Model
{
    /** @use HasFactory<ReportUploadBatchFactory> */
    use HasFactory;

    protected $fillable = [
        'uploaded_by',
        'department_id',
        'total_files',
        'status',
    ];

    protected $attributes = [
        'total_files' => 0,
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'total_files' => 'integer',
            'status' => UploadBatchStatus::class,
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function uploads(): HasMany
    {
        return $this->hasMany(ReportUpload::class, 'batch_id');
    }
}
