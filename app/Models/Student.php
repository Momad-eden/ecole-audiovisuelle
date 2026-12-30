<?php

namespace App\Models;

use App\Casts\PhoneNumber;
use App\Enums\Gender;
use App\Models\Concerns\BelongsToCampus;
use App\Services\StudentNumberService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use BelongsToCampus, HasFactory, SoftDeletes;

    protected $attributes = ['place_id' => null];

    /** `photo` : chemin sur le disque privé (`local`), jamais sur le disque public (données personnelles). */
    protected $fillable = [
        'place_id', 'student_number', 'first_name', 'last_name', 'gender', 'birth_date', 'birth_place',
        'nationality', 'phone', 'email', 'address', 'photo', 'notes',
    ];

    protected $casts = [
        'phone' => PhoneNumber::class,
        'gender' => Gender::class,
        'birth_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function (Student $student) {
            if (blank($student->student_number)) {
                $student->student_number = app(StudentNumberService::class)->generate();
            }
        });
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }
}
