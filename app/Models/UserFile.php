<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserFile extends Model
{
    protected $fillable = [
        'user_id',
        'filename',
        'filepath',
        'pages_count',
        'file_size_text',
    ];

    // علاقة belongsTo مع موديل User
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
