<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventTask extends Model
{
    protected $fillable = ['event_id', 'task_type', 'title', 'description', 'responsible_user_id', 'due_at', 'status', 'completed_at'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (EventTask $task): void {
            $task->completed_at = $task->status === 'completada' ? ($task->completed_at ?? now()) : null;
        });
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function responsibleUser()
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }
}
