<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One time booked. */
class Appointment extends Model
{
    protected $fillable = ['appointment_type_id', 'user_id', 'name', 'email', 'phone', 'note', 'starts_at', 'ends_at', 'language', 'token', 'reminded_at'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'reminded_at' => 'datetime'];

    public function type(): BelongsTo
    {
        return $this->belongsTo(AppointmentType::class, 'appointment_type_id');
    }

    /** As the person booking reads it, in the place's own time. */
    public function when(): string
    {
        $start = $this->starts_at->copy()->setTimezone($this->type->timezone);

        return $start->translatedFormat('l, j F Y, g:i a').' ('.$start->format('T').')';
    }
}
