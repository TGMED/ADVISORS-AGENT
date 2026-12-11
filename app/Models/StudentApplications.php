<?php

namespace App\Models;

use Database\Factories\StudentApplicationsFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class StudentApplications extends Model
{
    /**
     * @use HasFactory<StudentApplicationsFactory>
     * */
    use SoftDeletes, HasFactory;

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($model) {
            $model->agent_id = auth()->id();
        });
    }

    protected $fillable = [
        'agent_id',
        'bdm_officer_id',
        'course_id',
        'student_id',
        'class_of_degree',
        'additional_notes',
        'signature',
        'schools_of_choice',
        'country_of_preference',
        'application_documents',
        'status',
        'course_name',
        'study_level',
    ];

    protected $casts = [
        'schools_of_choice' => 'array',
        'country_of_preference' => 'array',
        'application_documents' => 'array',
    ];

    /**
     * The attributes that should be mutated to date.
     *
     * @var array
     */
    protected array $dates = [
        'deleted_at'
    ];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Courses::class, 'course_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Students::class, 'student_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class, 'student_application_id');
    }

    /**
     * Return the instance of the model's corresponding factory
     *
     * @return StudentApplicationsFactory
     */
    protected static function newFactory(): StudentApplicationsFactory
    {
        return StudentApplicationsFactory::new();
    }
}
