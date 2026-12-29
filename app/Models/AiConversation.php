<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiConversation extends Model
{
    protected $fillable = ['user_id', 'title', 'messages', 'pending', 'ai_change_id', 'steps'];

    protected $casts = ['messages' => 'encrypted:array', 'pending' => 'encrypted:array', 'steps' => 'integer'];
}
