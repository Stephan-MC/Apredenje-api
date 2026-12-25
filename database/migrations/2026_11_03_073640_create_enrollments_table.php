<?php

use App\Models\AcademicPeriod;
use App\Models\Staff;
use App\Models\Trainee;
use App\Models\Training;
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
        Schema::create('enrollments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignIdFor(Trainee::class, 'trainee_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->foreignIdFor(Training::class, 'training_id')->constrained('trainings')->restrictOnDelete();
            $table->foreignIdFor(AcademicPeriod::class)->constrained()->restrictOnDelete();
            $table->foreignIdFor(Staff::class, 'registrar_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->decimal('fee', 12, 2)->nullable()->comment('A custom fee to be paid by a student in case he has a scholarship and may need some deduction or increase');
            $table->string('fee_reason')->nullable()->comment('Reason for the deduction/increment of student fee');
            $table->softDeletes();
            $table->datetimes();

            $table->unique(['trainee_id', 'training_id', 'academic_period_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
