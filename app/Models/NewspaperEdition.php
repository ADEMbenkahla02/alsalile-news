<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NewspaperEdition extends Model
{
    protected $fillable = ['cover_media_id', 'edition_number', 'title', 'edition_date', 'pdf_path', 'status'];

    protected function casts(): array
    {
        return ['edition_date' => 'date'];
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'cover_media_id');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(EditionPage::class);
    }
}
