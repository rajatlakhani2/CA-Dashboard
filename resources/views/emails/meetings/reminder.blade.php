<x-mail::message>
# Meeting reminder

**{{ $meeting->title }}**

**When:** {{ $meeting->starts_at->format('l, j M Y') }}, {{ $meeting->timeLabel() }}
@if($meeting->client)
**Client:** {{ $meeting->client->name }}
@endif
@if($meeting->location)
**Where:** {{ $meeting->location }}
@endif
@if($meeting->notes)

{{ $meeting->notes }}
@endif

<x-mail::button :url="route('meetings.index')">
Open meetings
</x-mail::button>

{{ \App\Support\Branding::dashboardName() }}
</x-mail::message>
