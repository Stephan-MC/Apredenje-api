<?php

namespace App\Models;

use Database\Factories\QuizFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

#[Fillable(['training_id', 'academic_period_id', 'mark'])]
class Quiz extends Model
{
    /** @use HasFactory<QuizFactory> */
    use HasFactory, HasUlids;

    protected function casts(): array
    {
        return [
            'mark' => 'integer',
        ];
    }

    public function training(): BelongsTo
    {
        return $this->belongsTo(Training::class);
    }

    /**
     * Get the trainer assigned to the quiz's training.
     *
     * @return HasOneThrough<Trainer, Training, $this>
     */
    public function trainer(): HasOneThrough
    {
        return $this->hasOneThrough(
            Trainer::class,
            Training::class,
            'id',
            'id',
            'training_id',
            'trainer_id',
        );
    }

    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }
}
