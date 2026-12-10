<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Interaction extends Model
{
    protected $fillable = ['inquiry_id', 'quote_id', 'user_id', 'occurred_at', 'channel', 'outcome', 'notes', 'next_action', 'next_action_at', 'reminder_sent_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'next_action_at' => 'datetime', 'reminder_sent_at' => 'datetime'];
    }

    public function inquiry()
    {
        return $this->belongsTo(Inquiry::class);
    }

    public function quote()
    {
        return $this->belongsTo(Quote::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
