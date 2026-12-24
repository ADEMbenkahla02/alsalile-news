<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EditionPage extends Model
{
    protected $fillable = ['newspaper_edition_id', 'page_number', 'image_path', 'article_id'];

    public function edition(): BelongsTo
    {
        return $this->belongsTo(NewspaperEdition::class, 'newspaper_edition_id');
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
