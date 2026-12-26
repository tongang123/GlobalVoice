<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TranslationLog extends Model
{
    protected $fillable = [
        'user_id',
        'visitor_id',
        'type',
        'source_lang',
        'target_lang',
        'tone',
        'char_count',
        'provider',
        'file_extension',
    ];

    protected function casts(): array
    {
        return [
            'char_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
