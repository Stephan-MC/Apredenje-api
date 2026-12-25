<?php

namespace App\Models;

use App\Observers\EnrollmentObserver;
use App\Policies\EnrollmentPolicy;
use Database\Factories\EnrollmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

// TODO: Add softdeletes to this model and make sure it has no payments attached to it during delete or force-delete.
#[ObservedBy(EnrollmentObserver::class)]
#[UsePolicy(EnrollmentPolicy::class)]
#[Fillable('trainee_id', 'training_id', 'academic_period_id', 'registrar_id', 'fee', 'fee_reason')]
#[Table('enrollments')]
class Enrollment extends Pivot
{
    /** @use HasFactory<EnrollmentFactory> */
    use HasFactory, HasUlids;

    protected function casts(): array
    {
        return [];
    }

    public function trainee(): BelongsTo
    {
        return $this->belongsTo(Trainee::class, 'trainee_id');
    }

    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class, 'training_id');
    }

    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrar_id');
    }

    /**
     * Get the payments for the enrollment.
     *
     * @return MorphMany<Payment, $this>
     */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }
}
