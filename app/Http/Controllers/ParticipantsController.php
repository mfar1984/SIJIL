<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Participant;
use App\Models\Event;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ParticipantsController extends Controller
{
    /**
     * The only two registration types the tabs know how to display.
     * Anything else would make a participant invisible in the UI.
     */
    private const REGISTRATION_TYPES = ['verified', 'simplified'];

    /**
     * Display the participants management page with data from database.
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        // Deleting an event does not delete its participants, so the relation has
        // to be loaded with trashed rows included. Without it the Event column
        // rendered blank for every participant of a binned event, and organizers
        // lost those participants from the list altogether while an administrator
        // still saw them.
        $query = Participant::with(['event' => fn($q) => $q->withTrashed()]);

        // Everyone but an Administrator sees the participants of the events they
        // may see: their own, and for a Sub Admin those of its Organizers (read-only).
        if (!auth()->user()->hasRole('Administrator')) {
            $userEvents = \App\Support\AccountScope::scope(Event::withTrashed(), auth()->user())->pluck('id');
            $query->whereIn('event_id', $userEvents);
        }

        // Filter by registration type (tab)
        // 'verified' tab shows participants with IC/Passport verification
        // 'simplified' tab shows participants without IC/Passport verification
        $tab = $request->get('tab', 'verified');
        if ($tab === 'simplified') {
            $query->simplified();
        } else {
            $query->verified();
        }

        // Search functionality
        if ($request->filled('search')) {
            $searchTerm = $request->search;
            $query->where(function($q) use ($searchTerm) {
                $q->where('name', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('email', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('phone', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('identity_card', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('passport_no', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('organization', 'LIKE', "%{$searchTerm}%");
            });
        }

        // Filter by event
        if ($request->filled('event')) {
            $query->where('event_id', $request->event);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Get paginated results with per_page parameter
        $perPage = \App\Support\SystemSettings::perPage($request, 10);
        $participants = $query->orderBy('created_at', 'desc')->paginate($perPage);

        // Get events for filter dropdown
        if (auth()->user()->hasRole('Administrator')) {
            $events = Event::orderBy('name')->get();
        } else {
            $events = \App\Support\AccountScope::scope(Event::query(), auth()->user())->orderBy('name')->get();
        }

        return view('participants', [
            'participants' => $participants,
            'events' => $events,
            'activeTab' => $tab
        ]);
    }

    /**
     * Show the form for creating a new participant.
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        // Get available events based on user role
        if (auth()->user()->hasRole('Administrator')) {
            $events = Event::all();
        } else {
            $events = Event::where('user_id', auth()->id())->get();
        }

        return view('participants.create', [
            'events' => $events
        ]);
    }

    /**
     * Store a newly created participant in the database.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        // Validate the request. Email/IC/passport must be unique inside the
        // same event; soft-deleted rows in the Recycle Bin do not block reuse.
        // The create form has no status field (participants added by hand are
        // always active), so default it here rather than fail validation.
        if (! $request->filled('status')) {
            $request->merge(['status' => 'active']);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            // Email is deliberately not unique per event: one address legitimately
            // covers several people, such as a parent registering children or an
            // office registering staff. Who counts as a duplicate is decided by
            // App\Support\DuplicateRegistration after validation, which compares
            // IC and passport with formatting differences ignored - something a
            // plain unique rule cannot do, and the reason the admin form and the
            // public link used to disagree about "900101-01-1234" versus
            // "900101011234".
            'email' => ['required', 'email', 'max:255'],
            'phone' => 'nullable|string|max:20',
            'identity_card' => ['nullable', 'string', 'max:255'],
            'passport_no' => ['nullable', 'string', 'max:255'],
            'registration_type' => 'nullable|in:' . implode(',', self::REGISTRATION_TYPES),
            'date_of_birth' => 'nullable|date',
            'race' => 'nullable|string|max:100',
            'address1' => 'nullable|string|max:255',
            'address2' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'postcode' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'manual_state' => 'nullable|string|max:100',
            'manual_city' => 'nullable|string|max:100',
            'manual_postcode' => 'nullable|string|max:20',
            'gender' => 'nullable|in:male,female,other',
            'organization' => 'nullable|string|max:255',
            'job_title' => 'nullable|string|max:255',
            'event_id' => 'required|exists:events,id',
            'status' => 'required|in:active,inactive',
            'notes' => 'nullable|string',
        ]);

        // Check if the user has permission to add participants to this event
        $event = Event::findOrFail($request->event_id);
        if (!auth()->user()->hasRole('Administrator') && $event->user_id != auth()->id()) {
            return redirect()->route('participants')
                ->with('error', 'You do not have permission to add participants to this event.');
        }

        // A completed event should not keep collecting participants.
        if ($event->status === 'completed') {
            return back()->withInput()->withErrors([
                'event_id' => 'This event is marked as completed. Set its status back to active before adding participants.',
            ]);
        }

        // Respect the participant limit configured on the event.
        if ($event->isFull()) {
            return back()->withInput()->withErrors([
                'event_id' => "This event is full ({$event->max_participants} participants). Increase the limit on the event before adding more.",
            ]);
        }

        // Same rule as the public registration link, from the same class.
        $duplicate = \App\Support\DuplicateRegistration::find($event, [
            'name' => $request->name,
            'email' => $request->email,
            'identity_card' => $request->identity_card,
            'passport_no' => $request->passport_no,
        ]);

        if ($duplicate) {
            return back()->withInput()->withErrors([
                $duplicate['field'] => $duplicate['message'],
            ]);
        }

        // Process address fields
        $state = $request->state;
        $city = $request->city;
        $postcode = $request->postcode;
        
        // If "others" is selected for state, use the manual input fields
        if ($request->state == 'others') {
            $state = $request->manual_state;
            $city = $request->manual_city;
            $postcode = $request->manual_postcode;
        }

        // Create a new participant
        $participant = new Participant();
        $participant->name = $request->name;
        $participant->email = $request->email;
        $participant->phone = $request->phone;
        
        // Handle identity card and passport fields
        $participant->identity_card = $request->identity_card;
        $participant->passport_no = $request->passport_no;
        
        // Set registration_type based on form input (default to 'verified' if not provided).
        // Already validated above, so it can only be one of the known tabs.
        $participant->registration_type = $request->input('registration_type') ?: 'verified';
        
        $participant->date_of_birth = $request->date_of_birth;
        $participant->race = $request->race;
        
        // Update address fields individually
        $participant->address1 = $request->address1;
        $participant->address2 = $request->address2;
        $participant->city = $city;
        $participant->state = $state;
        $participant->postcode = $postcode;
        $participant->country = $request->country ?? 'Malaysia';
        
        $participant->gender = $request->gender;
        $participant->organization = $request->organization;
        $participant->job_title = $request->job_title;
        $participant->status = $request->status;
        $participant->event_id = $request->event_id;
        $participant->registration_date = now();
        $participant->notes = $request->notes;

        // Save the participant
        $participant->save();

        return redirect()->route('participants')
            ->with('success', 'Participant added successfully!');
    }

    /**
     * Display the specified participant.
     *
     * @param  int  $id
     * @return \Illuminate\View\View
     */
    public function show($id)
    {
        $participant = Participant::with('event')->findOrFail($id);

        // Check if the user has permission to view this participant (a Sub Admin
        // may view, read-only, the participants of its Organizers' events)
        if (!\App\Support\AccountScope::canView(auth()->user(), Event::withTrashed()->whereKey($participant->event_id)->value('user_id'))) {
            return redirect()->route('participants')
                ->with('error', 'You do not have permission to view this participant.');
        }

        // Get all attendance records for this participant, with attendance, session, and certificate
        $attendanceRecords = \App\Models\AttendanceRecord::with(['attendance.event', 'attendanceSession'])
            ->where('participant_id', $participant->id)
            ->get();

        // Get all certificates for this participant
        $certificates = \App\Models\Certificate::where('participant_id', $participant->id)->get();

        return view('participants.show', [
            'participant' => $participant,
            'attendanceRecords' => $attendanceRecords,
            'certificates' => $certificates,
        ]);
    }

    /**
     * Show the form for editing the specified participant.
     *
     * @param  int  $id
     * @return \Illuminate\View\View
     */
    public function edit($id)
    {
        $participant = Participant::findOrFail($id);

        // Check if the user has permission to edit this participant
        if (!$this->canAccessParticipant($participant)) {
            return redirect()->route('participants')
                ->with('error', 'You do not have permission to edit this participant.');
        }

        // Get available events based on user role
        if (auth()->user()->hasRole('Administrator')) {
            $events = Event::all();
        } else {
            $events = Event::where('user_id', auth()->id())->get();
        }

        return view('participants.edit', [
            'participant' => $participant,
            'events' => $events
        ]);
    }

    /**
     * Update the specified participant in the database.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, $id)
    {
        // Validate the request. Uniqueness is scoped to the target event and
        // ignores the record being edited.
        $request->validate([
            'name' => 'required|string|max:255',
            // See store(): duplicates are decided by App\Support\DuplicateRegistration
            // below, so that editing cannot reject what creating accepts.
            'email' => ['required', 'email', 'max:255'],
            'phone' => 'nullable|string|max:20',
            'identity_card' => ['nullable', 'string', 'max:255'],
            'passport_no' => ['nullable', 'string', 'max:255'],
            'registration_type' => 'nullable|in:' . implode(',', self::REGISTRATION_TYPES),
            'date_of_birth' => 'nullable|date',
            'race' => 'nullable|string|max:100',
            'address1' => 'nullable|string|max:255',
            'address2' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'postcode' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:100',
            'manual_state' => 'nullable|string|max:100',
            'manual_city' => 'nullable|string|max:100',
            'manual_postcode' => 'nullable|string|max:20',
            'gender' => 'nullable|in:male,female,other',
            'organization' => 'nullable|string|max:255',
            'job_title' => 'nullable|string|max:255',
            'event_id' => 'required|exists:events,id',
            'status' => 'required|in:active,inactive',
            'notes' => 'nullable|string',
        ]);

        $participant = Participant::findOrFail($id);

        // Check if the user has permission to update this participant
        if (!$this->canAccessParticipant($participant)) {
            return redirect()->route('participants')
                ->with('error', 'You do not have permission to update this participant.');
        }

        // Check if the user has permission to move participants to the target event
        if ($participant->event_id != $request->event_id) {
            $targetEvent = Event::findOrFail($request->event_id);
            if (!auth()->user()->hasRole('Administrator') && $targetEvent->user_id != auth()->id()) {
                return redirect()->route('participants')
                    ->with('error', 'You do not have permission to move participants to this event.');
            }

            // Moving into another event must respect that event's limit too.
            if ($targetEvent->isFull()) {
                return back()->withInput()->withErrors([
                    'event_id' => "\"{$targetEvent->name}\" is full ({$targetEvent->max_participants} participants).",
                ]);
            }
        }

        // Checked against the event being saved into, ignoring this row so it
        // cannot report itself as its own duplicate.
        $duplicate = \App\Support\DuplicateRegistration::find(
            Event::findOrFail($request->event_id),
            [
                'name' => $request->name,
                'email' => $request->email,
                'identity_card' => $request->identity_card,
                'passport_no' => $request->passport_no,
            ],
            (int) $id
        );

        if ($duplicate) {
            return back()->withInput()->withErrors([
                $duplicate['field'] => $duplicate['message'],
            ]);
        }

        // Process address fields
        $state = $request->state;
        $city = $request->city;
        $postcode = $request->postcode;
        
        // If "others" is selected for state, use the manual input fields
        if ($request->state == 'others') {
            $state = $request->manual_state;
            $city = $request->manual_city;
            $postcode = $request->manual_postcode;
        }

        // Update the participant
        $participant->name = $request->name;
        $participant->email = $request->email;
        $participant->phone = $request->phone;
        
        // Handle identity card and passport fields
        $participant->identity_card = $request->identity_card;
        $participant->passport_no = $request->passport_no;

        // Keep the tab in sync: a participant who now has an IC or passport
        // belongs in Verified, otherwise in Simplified. An explicit value from
        // the form always wins.
        $participant->registration_type = $request->input('registration_type')
            ?: ((filled($request->identity_card) || filled($request->passport_no)) ? 'verified' : 'simplified');

        $participant->date_of_birth = $request->date_of_birth;
        $participant->race = $request->race;
        
        // Update address fields individually
        $participant->address1 = $request->address1;
        $participant->address2 = $request->address2;
        $participant->city = $city;
        $participant->state = $state;
        $participant->postcode = $postcode;
        $participant->country = $request->country ?? 'Malaysia';
        
        $participant->gender = $request->gender;
        $participant->organization = $request->organization;
        $participant->job_title = $request->job_title;
        $participant->status = $request->status;
        $participant->event_id = $request->event_id;
        $participant->notes = $request->notes;

        // Save the participant
        $participant->save();

        return redirect()->route('participants')
            ->with('success', 'Participant updated successfully!');
    }

    /**
     * Remove the specified participant from the database.
     *
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy($id)
    {
        $participant = Participant::findOrFail($id);

        // Check if the user has permission to delete this participant
        if (!$this->canAccessParticipant($participant)) {
            return redirect()->route('participants')
                ->with('error', 'You do not have permission to delete this participant.');
        }

        // Soft delete: the row stays in the database, so the participant's
        // certificates and attendance records are untouched. It can be brought
        // back from Settings > Global Config > Recycle Bin.
        $certificateCount = \App\Models\Certificate::where('participant_id', $participant->id)->count();
        $participant->delete();

        $message = 'Participant moved to Recycle Bin. You can restore it from Settings → Global Config → Recycle Bin.';

        if ($certificateCount > 0) {
            $message .= " {$certificateCount} certificate(s) belonging to this participant were kept.";
        }

        return redirect()->route('participants')->with('success', $message);
    }

    /**
     * Check if the current user has permission to access a participant.
     *
     * @param  \App\Models\Participant  $participant
     * @return bool
     */
    private function canAccessParticipant(Participant $participant)
    {
        // Administrator can access all participants
        if (auth()->user()->hasRole('Administrator')) {
            return true;
        }

        // Organizer can only access participants from their events
        $event = Event::find($participant->event_id);
        return $event && $event->user_id == auth()->id();
    }

    /**
     * Export participants to Excel based on current filters.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function export(Request $request)
    {
        // Same trashed-event handling as index(), so the export matches the page.
        $query = Participant::with(['event' => fn($q) => $q->withTrashed()]);

        // Everyone but an Administrator sees the participants of the events they
        // may see: their own, and for a Sub Admin those of its Organizers (read-only).
        if (!auth()->user()->hasRole('Administrator')) {
            $userEvents = \App\Support\AccountScope::scope(Event::withTrashed(), auth()->user())->pluck('id');
            $query->whereIn('event_id', $userEvents);
        }

        // Respect the active tab, exactly like index() does. Without this the
        // export always returned both registration types.
        if ($request->get('tab', 'verified') === 'simplified') {
            $query->simplified();
        } else {
            $query->verified();
        }

        // Apply same filters as index method
        if ($request->filled('search')) {
            $searchTerm = $request->search;
            $query->where(function($q) use ($searchTerm) {
                $q->where('name', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('email', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('phone', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('identity_card', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('passport_no', 'LIKE', "%{$searchTerm}%")
                  ->orWhere('organization', 'LIKE', "%{$searchTerm}%");
            });
        }

        if ($request->filled('event')) {
            $query->where('event_id', $request->event);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Order by created_at
        $query->orderBy('created_at', 'desc');

        // Generate filename with timestamp, naming the tab that was exported
        $tab = $request->get('tab', 'verified') === 'simplified' ? 'simplified' : 'verified';
        $filename = "participants_{$tab}_" . date('Y-m-d_His') . '.xlsx';

        // Export to Excel
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\ParticipantsExport($query),
            $filename
        );
    }
} 