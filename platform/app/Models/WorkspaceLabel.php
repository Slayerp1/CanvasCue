<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class WorkspaceLabel extends Model
{
    protected $fillable = ['public_id', 'workspace_id', 'name', 'color'];

    protected static function booted(): void
    {
        static::creating(function (WorkspaceLabel $label): void {
            $label->public_id ??= (string) Str::ulid();
        });
    }
}
