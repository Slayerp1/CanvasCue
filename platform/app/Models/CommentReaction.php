<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommentReaction extends Model
{
    /** The only reactions accepted; keeps the UI predictable and the input bounded. */
    public const ALLOWED = ['👍', '❤️', '🎉', '😄', '👀', '✅'];

    protected $fillable = ['comment_id', 'user_id', 'guest_identity_id', 'emoji'];
}
