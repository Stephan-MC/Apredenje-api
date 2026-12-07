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
     * @return HasManyThrough<Result::class, Student::class, $this>
     */
    public function results(): HasManyThrough
    {
        return $this->hasManyThrough(Result::class, Student::class);
    }

    /**
     * Get the student enrollments for the trainee.
     *
     * @return HasMany<Student, $this>
     */
    public function students(): HasMany
    {
        return $this->hasMany(Student::class, 'trainee_id');
    }

    /**
     * @return BelongsToMany<Training::class, $this>
     */
    public function enrolledTrainings(): BelongsToMany
    {
        return $this->belongsToMany(Training::class, 'students', 'trainee_id', 'training_id')
            ->withPivot(['academic_period_id', 'fee', 'fee_reason', 'registrar_id'])
            ->using(Student::class);
    }
}
