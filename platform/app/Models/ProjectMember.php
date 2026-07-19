<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMember extends Model
{
    protected $fillable = [
        'project_id',
        'user_id',
    ];

    /** @return BelongsTo<Project, ProjectMember> */
    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, ProjectMember> */
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
