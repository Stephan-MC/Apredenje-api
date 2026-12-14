<?php

namespace App\Models;

use App\Observers\SessionObserver;
use Database\Factories\SessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

#[ObservedBy(SessionObserver::class)]
#[Fillable('training_id', 'academic_period_id', 'time', 'duration')]
#[Table('training_sessions')]
class Session extends Model
{
    /** @use HasFactory<SessionFactory> */
    use HasFactory, HasUlids;

    protected function casts(): array
    {
        return [
            'time' => 'datetime',
            'duration' => 'integer',
        ];
    }

    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    /**
     * Scope a query to sessions taught by the given trainer directly or through a batch.
     *
     * @param  Builder<Session>  $query
     */
    #[Scope]
    public function forTrainer(Builder $query, string $trainerId): void
    {
        $query->where(function (Builder $scoped) use ($trainerId): void {
            $scoped->whereHas('training', fn (Builder $training) => $training->where('trainer_id', $trainerId))
                ->orWhereHas('batches', fn (Builder $batch) => $batch->where('trainer_id', $trainerId));
        });
    }

    /**
     * Scope a query to sessions relevant to the given user (as trainer or enrolled trainee).
     *
     * @param  Builder<Session>  $query
     */
    #[Scope]
    public function forUser(Builder $query, User $user): void
    {
        $query->where(function (Builder $scoped) use ($user): void {
            $scoped->whereHas('training', fn (Builder $training) => $training->where('trainer_id', $user->id))
                ->orWhereHas('batches', fn (Builder $batch) => $batch->where('trainer_id', $user->id))
                ->orWhereExists(function (QueryBuilder $registrationQuery) use ($user): void {
                    $registrationQuery->selectRaw('1')
                        ->from('registrations')
                        ->whereColumn('registrations.training_id', 'training_sessions.training_id')
                        ->whereColumn('registrations.academic_period_id', 'training_sessions.academic_period_id')
                        ->where('registrations.trainee_id', $user->id);
                });
        });
    }
}
