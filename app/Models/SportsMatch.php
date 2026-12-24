<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SportsMatch extends Model
{
    protected $fillable = ['season_id', 'home_team_id', 'away_team_id', 'scheduled_at', 'status', 'home_score', 'away_score', 'venue'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime'];
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }
}
