<?php

namespace App\Http\Controllers\Resident;

use App\Http\Controllers\Controller;
use App\Models\{Appointment, AppointmentSlot, DocumentRequest, Resident};
use App\Services\AuditService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AppointmentController extends Controller
{
    public function index()
    {
        $resident = $this->resident();
        if (! $resident) {
            return redirect()->route('resident.profile.edit')
                ->with('warning', 'Please complete your resident profile first.');
        }
        $appointments = $resident->appointments()->with('documentRequest.documentType')->latest('appointment_date')->paginate(15);

        return view('resident.appointments.index', compact('appointments'));
    }

    public function create(?DocumentRequest $documentRequest = null)
    {
        $resident = $this->resident();
        if (! $resident) {
            return redirect()->route('resident.profile.edit')
                ->with('warning', 'Please complete your resident profile first.');
        }

        if ($documentRequest && $documentRequest->resident_id !== $resident->id) {
            abort(403);
        }

        $availableSchedules = AppointmentSlot::available()
            ->fromToday()
            ->orderBy('slot_date')
            ->orderBy('slot_time')
            ->get();

        $availableDates = $availableSchedules
            ->map(fn (AppointmentSlot $slot) => $slot->dateKey())
            ->unique()
            ->values();

        $defaultDate = old('slot_date', $availableDates->first() ?? today()->toDateString());

        $availableTimes = $this->bookingOptionsForDate($availableSchedules, $defaultDate);

        return view('resident.appointments.create', compact('documentRequest', 'defaultDate', 'availableDates', 'availableTimes'));
    }

    public function store(Request $request)
    {
        $resident = $this->resident();
        if (! $resident) {
            return redirect()->route('resident.profile.edit')
                ->with('warning', 'Please complete your resident profile first.');
        }

        $request->validate([
            'document_request_id' => 'nullable|exists:document_requests,id',
            'slot_date' => 'required|date|after_or_equal:today',
            'schedule_id' => 'required|exists:appointment_slots,id',
        ]);

        if ($request->filled('document_request_id')) {
            $dr = DocumentRequest::findOrFail($request->document_request_id);
            abort_if($dr->resident_id !== $resident->id, 403);
        }

        $slot = AppointmentSlot::available()->find($request->schedule_id);

        if (! $slot || ! $slot->matchesDate($request->slot_date)) {
            return back()
                ->withInput()
                ->withErrors(['slot_date' => 'Selected schedule is not available.']);
        }

        if (! $slot->hasCapacity()) {
            return back()
                ->withInput()
                ->withErrors(['slot_date' => 'This slot is fully booked.']);
        }

        $appt = Appointment::create([
            'document_request_id' => $request->document_request_id,
            'resident_id' => $resident->id,
            'schedule_id' => $slot->id,
            'appointment_date' => $slot->dateKey(),
            'appointment_time' => $slot->timeKey(),
            'status' => 'scheduled',
        ]);

        AuditService::log('Appointments', 'resident_book', null, $appt->toArray(), $appt->appointment_number);

        return redirect()->route('resident.appointments.show', $appt)->with('success', 'Appointment scheduled.');
    }

    public function show(Appointment $appointment)
    {
        $resident = $this->resident();
        abort_if(! $resident || $appointment->resident_id !== $resident->id, 403);
        $appointment->load(['documentRequest.documentType']);

        return view('resident.appointments.show', compact('appointment'));
    }

    public function reschedule(Request $request, Appointment $appointment)
    {
        $resident = $this->resident();
        abort_if(! $resident || $appointment->resident_id !== $resident->id, 403);

        $request->validate([
            'slot_date' => 'required|date|after_or_equal:today',
            'slot_time' => 'required|date_format:H:i',
        ]);

        $appointment->update([
            'appointment_date' => $request->slot_date,
            'appointment_time' => AppointmentSlot::normalizeTime($request->slot_time),
            'status' => 'rescheduled',
        ]);

        return back()->with('success', 'Appointment rescheduled.');
    }

    public function cancel(Appointment $appointment)
    {
        $resident = $this->resident();
        abort_if(! $resident || $appointment->resident_id !== $resident->id, 403);
        $appointment->update(['status' => 'cancelled']);

        return back()->with('success', 'Appointment cancelled.');
    }

    public function getAvailableSlots(Request $request)
    {
        $request->validate(['date' => 'required|date']);

        $slots = AppointmentSlot::available()
            ->whereDate('slot_date', $request->date)
            ->orderBy('slot_time')
            ->get()
            ->map(fn (AppointmentSlot $slot) => $slot->toBookingOption())
            ->filter(fn (array $slot) => $slot['available'])
            ->values();

        return response()->json($slots);
    }

    private function bookingOptionsForDate($schedules, string $date): \Illuminate\Support\Collection
    {
        return $schedules
            ->filter(fn (AppointmentSlot $slot) => $slot->dateKey() === Carbon::parse($date)->toDateString())
            ->map(fn (AppointmentSlot $slot) => $slot->toBookingOption())
            ->filter(fn (array $slot) => $slot['available'])
            ->values();
    }

    private function resident(): ?Resident
    {
        return auth()->user()->resident;
    }
}
