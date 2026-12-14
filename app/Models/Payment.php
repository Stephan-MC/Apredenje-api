<?php

namespace App\Models;

use App\Observers\PaymentObserver;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy(PaymentObserver::class)]
#[Fillable(['registration_id', 'registrar_id', 'amount'])]
class Payment extends Model
{
    protected $with = ['registration.trainee'];

    /** @use HasFactory<PaymentFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    public function training(): HasOneThrough
    {
        return $this->hasOneThrough(Training::class, Registration::class, 'id', 'id', 'registration_id', 'training_id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrar_id');
    }
}
