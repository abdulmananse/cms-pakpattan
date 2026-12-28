<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SourceVerificationLog extends Model
{
    public $timestamps = false;

    protected $table = 'source_verification_logs';

    protected $fillable = [
        'source_id',
        'changed_by',
        'old_requires_verification',
        'new_requires_verification',
        'old_supervisor_id',
        'new_supervisor_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'old_requires_verification' => 'boolean',
            'new_requires_verification' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function changedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function oldSupervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'old_supervisor_id');
    }

    public function newSupervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'new_supervisor_id');
    }
}
