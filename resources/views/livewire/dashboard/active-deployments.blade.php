@php
    $activity = $this->activity;
@endphp

<div wire:poll.3000ms="refreshDeployments" @class(['min-w-0', 'mb-0!' => $activity->isNotEmpty(), 'hidden' => $activity->isEmpty()])>
    @if ($activity->isNotEmpty())
        <section class="section-island @container mb-0! min-w-0">
            <x-section-heading title="Recent activity"
                :subtitle="$this->showsAuditLog ? 'Latest deployments and changes.' : 'Latest deployments.'" />

            {{-- Simple rows: initials, "<name> <what>", and a relative time. Each row opens the deployment or the audit log. --}}
            <ul class="activity-feed">
                @foreach ($activity as $entry)
                    @php
                        $initials = collect(preg_split('/[\s_-]+/', $entry['name'], -1, PREG_SPLIT_NO_EMPTY))
                            ->take(2)->map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)))->join('') ?: '?';
                    @endphp
                    <li wire:key="dashboard-activity-{{ $entry['key'] }}" class="activity-entry">
                        <a href="{{ $entry['href'] }}" {{ wireNavigate() }} class="activity-open"
                            aria-label="{{ trim($entry['name'].' '.$entry['text']) }}"></a>
                        <span class="activity-avatar" aria-hidden="true">{{ $initials }}</span>
                        <div class="activity-text">
                            <b>{{ $entry['name'] }}</b> {{ $entry['text'] }}
                            <div class="activity-time">
                                <span @class(['activity-tone', 'is-'.$entry['tone']]) aria-hidden="true"></span>
                                @if ($entry['at'])
                                    <x-ui.time :datetime="$entry['at']" format="narrow" />
                                @else
                                    <span>-</span>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
