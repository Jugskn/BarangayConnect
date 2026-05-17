<?php

namespace Tests\Feature;

use App\Models\{Appointment, AppointmentSlot, Resident, Role, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ResidentAppointmentBookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_resident_can_book_available_slot(): void
    {
        $role = Role::create(['name' => 'Resident', 'slug' => 'resident']);
        $user = User::create([
            'name' => 'Juan Dela Cruz',
            'email' => 'resident@email.com',
            'password' => Hash::make('password'),
            'role_id' => $role->id,
            'status' => 'active',
        ]);
        $resident = Resident::create([
            'user_id' => $user->id,
            'full_name' => 'Juan Dela Cruz',
            'gender' => 'male',
            'birthdate' => '1990-05-15',
            'civil_status' => 'single',
            'address' => 'Sample address',
        ]);

        $slot = AppointmentSlot::create([
            'slot_date' => now()->addDay()->toDateString(),
            'slot_time' => AppointmentSlot::normalizeTime('09:00'),
            'max_appointments' => 2,
            'is_available' => true,
        ]);

        $response = $this->actingAs($user)->post(route('resident.appointments.store'), [
            'slot_date' => $slot->dateKey(),
            'schedule_id' => $slot->id,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('appointments', [
            'resident_id' => $resident->id,
            'schedule_id' => $slot->id,
            'appointment_date' => $slot->dateKey(),
            'appointment_time' => $slot->timeKey(),
            'status' => 'scheduled',
        ]);
    }

    public function test_booking_rejects_mismatched_slot_date(): void
    {
        $role = Role::create(['name' => 'Resident', 'slug' => 'resident']);
        $user = User::create([
            'name' => 'Juan Dela Cruz',
            'email' => 'resident@email.com',
            'password' => Hash::make('password'),
            'role_id' => $role->id,
            'status' => 'active',
        ]);
        Resident::create([
            'user_id' => $user->id,
            'full_name' => 'Juan Dela Cruz',
            'gender' => 'male',
            'birthdate' => '1990-05-15',
            'civil_status' => 'single',
            'address' => 'Sample address',
        ]);

        $slot = AppointmentSlot::create([
            'slot_date' => now()->addDays(2)->toDateString(),
            'slot_time' => AppointmentSlot::normalizeTime('10:00'),
            'max_appointments' => 1,
            'is_available' => true,
        ]);

        $response = $this->actingAs($user)->post(route('resident.appointments.store'), [
            'slot_date' => now()->addDay()->toDateString(),
            'schedule_id' => $slot->id,
        ]);

        $response->assertSessionHasErrors('slot_date');
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_booking_rejects_fully_booked_slot(): void
    {
        $role = Role::create(['name' => 'Resident', 'slug' => 'resident']);
        $user = User::create([
            'name' => 'Juan Dela Cruz',
            'email' => 'resident@email.com',
            'password' => Hash::make('password'),
            'role_id' => $role->id,
            'status' => 'active',
        ]);
        $resident = Resident::create([
            'user_id' => $user->id,
            'full_name' => 'Juan Dela Cruz',
            'gender' => 'male',
            'birthdate' => '1990-05-15',
            'civil_status' => 'single',
            'address' => 'Sample address',
        ]);

        $slot = AppointmentSlot::create([
            'slot_date' => now()->addDay()->toDateString(),
            'slot_time' => AppointmentSlot::normalizeTime('11:00'),
            'max_appointments' => 1,
            'is_available' => true,
        ]);

        Appointment::create([
            'resident_id' => $resident->id,
            'schedule_id' => $slot->id,
            'appointment_date' => $slot->dateKey(),
            'appointment_time' => $slot->timeKey(),
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($user)->post(route('resident.appointments.store'), [
            'slot_date' => $slot->dateKey(),
            'schedule_id' => $slot->id,
        ]);

        $response->assertSessionHasErrors('slot_date');
        $this->assertDatabaseCount('appointments', 1);
    }
}
