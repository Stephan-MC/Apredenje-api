<?php

use App\Models\Registration;
use App\Models\Staff;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignIdFor(Registration::class, 'registration_id')
                ->constrained()
                ->restrictOnDelete();
            $table->foreignIdFor(Staff::class, 'registrar_id')
                ->nullable()
                ->comment('The Person who collected the money and issue a physical receipt to the trainee')
                ->constrained('users')
                ->nullOnDelete();
            $table->decimal('amount', 12, 2)->comment('The amount paid for a given payment');
            $table->softDeletes();
            $table->datetimes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
