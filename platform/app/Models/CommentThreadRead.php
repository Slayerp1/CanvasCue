<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommentThreadRead extends Model
{
    protected $fillable = ['user_id', 'comment_thread_id', 'last_read_at'];

    protected function casts(): array
    {
        return ['last_read_at' => 'datetime'];
    }
}
