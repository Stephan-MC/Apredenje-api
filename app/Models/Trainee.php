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
use Illuminate\Database\Eloquent\Relations\HasOne;

#[ObservedBy(TraineeObserver::class)]
#[Table('users')]
class Trainee extends User
{
    use HasFactory, HasUlids;

    protected $with = ['roles', 'registration'];

    public function newQuery(): Builder
    {
        return parent::newQuery()->whereIs('trainee');
    }

    /**
     * @return HasManyThrough<Result, Enrollment, $this>
     */
    public function results(): HasManyThrough
    {
        return $this->hasManyThrough(Result::class, Enrollment::class);
    }

    /**
     * Get the lifetime registration payment attached directly to the trainee.
     *
     * @return HasOne<Payment, $this>
     */
    public function registration(): HasOne
    {
        return $this->hasOne(Payment::class, 'payable_id')
            ->where('payable_type', 'trainee');
    }

    /**
     * Get the registration payments attached directly to the trainee.
     *
     * @return HasMany<Payment, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Payment::class, 'payable_id')
            ->where('payable_type', 'trainee');
    }

    /**
     * Get the enrollment payments for the trainee across all enrollments.
     *
     * @return HasManyThrough<Payment, Enrollment, $this>
     */
    public function payments(): HasManyThrough
    {
        return $this->hasManyThrough(Payment::class, Enrollment::class, 'trainee_id', 'payable_id')
            ->where('payments.payable_type', (new Enrollment)->getMorphClass());
    }

    /**
     * Get the enrollments for the trainee.
     *
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'trainee_id');
    }

    /**
     * @return BelongsToMany<Training, $this, Enrollment>
     */
    public function enrolledTrainings(): BelongsToMany
    {
        return $this->belongsToMany(Training::class, Enrollment::class, 'trainee_id', 'training_id')
            ->withPivot(['academic_period_id', 'fee', 'fee_reason', 'registrar_id'])
            ->using(Enrollment::class);
    }
}
