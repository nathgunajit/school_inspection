{{-- V15 (26-11-2026): every in-app alert of the signed-in user (next-day schools, reminders, list changes)
     15-12-2026 (round 34, user request "notification read / unread different colour; remove all from the list"): unread rows
     are blue (is-unread, New pill), read ones plain (is-read); a × removes one alert (alerts.destroy), Clear all removes every
     alert (alerts.clear). --}}
<x-layouts.app title="Alerts">
    <x-slot:actions>
        @if (auth()->user()->unreadNotifications()->exists())
            <form method="POST" action="{{ route('alerts.read-all') }}">@csrf<button class="btn btn-light"><i class="bi bi-check2-all"></i><span class="d-none d-sm-inline">Mark all as read</span></button></form>
        @endif
        @if ($alerts->total())
            <form method="POST" action="{{ route('alerts.clear') }}" onsubmit="return confirm('Remove every alert from your list?')">@csrf @method('DELETE')
                <button class="btn btn-light text-danger"><i class="bi bi-trash3"></i><span class="d-none d-sm-inline">Clear all</span></button></form>
        @endif
    </x-slot:actions>
    @if ($alerts->isEmpty())
        <x-empty-state icon="bi-bell" title="No alerts yet" text="The next working day's schools, reminders for pending schools and changes to your list appear here." />
    @else
        <div class="d-flex gap-3 mb-2 ms-1">
            <span class="alert-legend"><i class="u"></i>Unread</span><span class="alert-legend"><i class="r"></i>Read</span>
        </div>
        <div class="dash-panel">
            @foreach ($alerts as $a)
                <div class="alert-row {{ $a->read_at ? 'is-read' : 'is-unread' }}">
                    <a href="{{ route('alerts.open', $a->id) }}" class="alert-go">
                        <span class="alert-ico"><i class="bi {{ $a->data['icon'] ?? 'bi-bell' }}"></i></span>
                        <span class="flex-grow-1 min-w-0">
                            <span class="d-block fw-semibold text-body">{{ $a->data['title'] ?? 'Alert' }}</span>
                            @if (! empty($a->data['body']))<span class="d-block text-sm text-secondary">{{ $a->data['body'] }}</span>@endif
                            <span class="d-block text-xs text-secondary when">{{ $a->created_at->format('d M Y, h:i A') }}</span>
                        </span>
                        @unless ($a->read_at)<span class="alert-new">New</span>@endunless
                    </a>
                    <form method="POST" action="{{ route('alerts.destroy', $a->id) }}" class="d-flex">@csrf @method('DELETE')
                        <button class="alert-del" title="Remove this alert" aria-label="Remove alert: {{ $a->data['title'] ?? 'Alert' }}"><i class="bi bi-x-lg"></i></button>
                    </form>
                </div>
            @endforeach
        </div>
        <div class="mt-3">{{ $alerts->links() }}</div>
    @endif
</x-layouts.app>
