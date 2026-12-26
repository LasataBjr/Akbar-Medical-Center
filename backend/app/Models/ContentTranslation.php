<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentTranslation extends Model
{
    use HasFactory;

    protected $fillable = [
        'content_page_id',
        'locale',
        'title',
        'content',
        'meta_title',
        'meta_description',
    ];

    public function page(): BelongsTo
    {
        return $this->belongsTo(
            ContentPage::class,
            'content_page_id'
        );
    }
}
