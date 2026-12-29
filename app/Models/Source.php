<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Source extends Model
{
    use HasUuid;

    protected $table = 'sources';
    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'ordering',
        'is_active',
        'requires_verification',
        'primary_supervisor_id',
        'verification_updated_by',
        'verification_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'requires_verification' => 'boolean',
            'verification_updated_at' => 'datetime',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    public function primarySupervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'primary_supervisor_id');
    }

    public function verificationUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verification_updated_by');
    }

    public function verificationLogs(): HasMany
    {
        return $this->hasMany(SourceVerificationLog::class, 'source_id')->orderByDesc('created_at');
    }

    public function requiresSupervisorVerification(): bool
    {
        return (bool) $this->requires_verification;
    }

    /**
     * Get all of the complaints for the Source
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class, 'source_id');
    }
    
    /**
     * Get all of the pending complaints for the Source
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function pending_complaints(): HasMany
    {
        return $this->hasMany(Complaint::class, 'source_id')->where('complaint_status', 0);
    }
    
    /**
     * Get all of the resolved complaints for the Source
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function resolved_complaints(): HasMany
    {
        return $this->hasMany(Complaint::class, 'source_id')->where('complaint_status', 1);
    }

    /**
     * Get all complaints awaiting supervisor verification for the Source
     */
    public function awaiting_verification_complaints(): HasMany
    {
        return $this->hasMany(Complaint::class, 'source_id')
            ->where('complaint_status', Complaint::STATUS_AWAITING_VERIFICATION);
    }
}
