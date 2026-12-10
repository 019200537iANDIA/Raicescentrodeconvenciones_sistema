<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Contract extends Model implements HasMedia
{
    use InteractsWithMedia;

    protected $fillable = ['event_id', 'version_number', 'status', 'terms_snapshot', 'total_amount', 'document_path', 'issued_at', 'signed_at', 'created_by'];

    protected function casts(): array
    {
        return ['terms_snapshot' => 'array', 'total_amount' => 'decimal:2', 'issued_at' => 'datetime', 'signed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Contract $contract): void {
            $contract->version_number ??= ((int) static::query()->where('event_id', $contract->event_id)->max('version_number')) + 1;
            $contract->created_by ??= auth()->id();
        });
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('documentos')->singleFile();
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }
}
