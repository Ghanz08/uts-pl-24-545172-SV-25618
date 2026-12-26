<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IdeaMilestone extends Model
{
    /** Business rule (PRD AC 2–3): at most this many unfinished steps per idea. */
    public const MAX_OPEN = 5;

    protected $fillable = ['title', 'done_at'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    public function projectIdea(): BelongsTo
    {
        return $this->belongsTo(ProjectIdea::class);
    }

    public function isDone(): bool
    {
        return $this->done_at !== null;
    }
}
