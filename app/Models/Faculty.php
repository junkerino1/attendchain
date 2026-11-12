<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Faculty extends Model
{
    protected $table = 'faculties';

    protected $fillable = [
        'code',
        'name',
    ];

    public function programmes(): HasMany
    {
        return $this->hasMany(Programme::class, 'faculty_id');
    }

    public function teachers(): HasMany
    {
        return $this->hasMany(Teacher::class, 'faculty_id');
    }

    public function venues(): HasMany
    {
        return $this->hasMany(Venue::class, 'faculty_id');
    }
}

