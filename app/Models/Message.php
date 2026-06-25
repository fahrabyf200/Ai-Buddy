<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    // Tambahkan baris ini agar Laravel mengizinkan penyimpanan data
    protected $fillable = [
        'sender',
        'content',
        'grammar_correction'
    ];
}
