<?php

namespace App\Models;

use App\Observers\RegistrationObserver;
use App\Policies\RegistrationPolicy;
use Database\Factories\RegistrationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

#[ObservedBy(RegistrationObserver::class)]
#[UsePolicy(RegistrationPolicy::class)]
#[Fillable('trainee_id', 'training_id', 'academic_period_id', 'registrar_id', 'fee', 'fee_reason')]
#[Table('registrations')]
class Registration extends Pivot
{
    /** @use HasFactory<RegistrationFactory> */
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
     * Get the payments for the registration.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'registration_id');
    }
}
