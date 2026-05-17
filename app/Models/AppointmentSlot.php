<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AppointmentSlot extends Model
{
    protected $fillable = [
        'slot_date', 'slot_time', 'max_appointments', 'is_available',
    ];

    protected $casts = [
        'slot_date' => 'date',
        'is_available' => 'boolean',
    ];

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('is_available', true);
    }

    public function scopeFromToday(Builder $query): Builder
    {
        return $query->whereDate('slot_date', '>=', today()->toDateString());
    }

    public function dateKey(): string
    {
        return $this->slot_date->toDateString();
    }

    public function timeKey(): string
    {
        return self::normalizeTime($this->slot_time);
    }

    public static function normalizeTime(mixed $time): string
    {
        if ($time instanceof Carbon) {
            return $time->format('H:i:s');
        }

        $value = trim((string) $time);

        if (preg_match('/^\d{1,2}:\d{2}$/', $value)) {
            return $value . ':00';
        }

        if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $value)) {
            return $value;
        }

        return Carbon::parse($value)->format('H:i:s');
    }

    public function matchesDate(string $date): bool
    {
        return $this->dateKey() === Carbon::parse($date)->toDateString();
    }

    public function bookedCount(): int
    {
        $time = self::normalizeTime($this->slot_time);
        $shortTime = substr($time, 0, 5);

        return Appointment::query()
            ->whereIn('status', ['scheduled', 'confirmed', 'rescheduled'])
            ->where(function (Builder $query) use ($time, $shortTime) {
                $query->where('schedule_id', $this->id)
                    ->orWhere(function (Builder $legacy) use ($time, $shortTime) {
                        $legacy->whereNull('schedule_id')
                            ->whereDate('appointment_date', $this->slot_date)
                            ->where(function (Builder $timeQuery) use ($time, $shortTime) {
                                $timeQuery->where('appointment_time', $time)
                                    ->orWhere('appointment_time', $shortTime)
                                    ->orWhereTime('appointment_time', $time);
                            });
                    });
            })
            ->count();
    }

    public function hasCapacity(): bool
    {
        return $this->is_available && $this->bookedCount() < $this->max_appointments;
    }

    public function toBookingOption(): array
    {
        return [
            'id' => $this->id,
            'time' => Carbon::createFromFormat('H:i:s', self::normalizeTime($this->slot_time))->format('H:i'),
            'label' => Carbon::createFromFormat('H:i:s', self::normalizeTime($this->slot_time))->format('g:i A'),
            'available' => $this->hasCapacity(),
        ];
    }
}
