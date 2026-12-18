<?php

namespace App\Models;

use App\Observers\TraineeObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[ObservedBy(TraineeObserver::class)]
#[Table('users')]
class Trainee extends User
{
    use HasFactory, HasUlids;

    public function newQuery(): Builder
    {
        return parent::newQuery()->whereIs('trainee');
    }

    /**
     * @return HasManyThrough<Result, Registration, $this>
     */
    public function results(): HasManyThrough
    {
        return $this->hasManyThrough(Result::class, Registration::class);
    }

    /**
     * Get the payments for the trainee across all registrations.
     *
     * @return HasManyThrough<Payment, Registration, $this>
     */
    public function payments(): HasManyThrough
    {
        return $this->hasManyThrough(Payment::class, Registration::class, 'trainee_id', 'registration_id');
    }

    /**
     * Get the registrations for the trainee.
     *
     * @return HasMany<Registration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class, 'trainee_id');
    }

    /**
     * @return BelongsToMany<Training, $this, Registration>
     */
    public function enrolledTrainings(): BelongsToMany
    {
        return $this->belongsToMany(Training::class, 'registrations', 'trainee_id', 'training_id')
            ->withPivot(['academic_period_id', 'fee', 'fee_reason', 'registrar_id'])
            ->using(Registration::class);
    }
}
