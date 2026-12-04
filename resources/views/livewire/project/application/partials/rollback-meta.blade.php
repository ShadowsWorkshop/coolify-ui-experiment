{{-- The facts of a version on the rollback rail: commit, deployment, when, where. --}}
@php
    $link = $commitUrl($version['tag']);
    $label = preg_match('/^[0-9a-f]{7,}$/i', $version['tag']) ? substr($version['tag'], 0, 7) : $version['tag'];
@endphp
@php $isCommit = (bool) preg_match('/^[0-9a-f]{7,}$/i', $version['tag']); @endphp
@if ($link)
    <a href="{{ $link }}" target="_blank" rel="noopener noreferrer" class="rb-link tabular-nums" title="Open the commit">{{ $label }}</a>
@elseif ($isCommit)
    <span class="tabular-nums">{{ $label }}</span>
@else
    <span>Tag {{ $label }}{{ $version['is_current'] ? '' : ', not a commit: it cannot run again' }}</span>
@endif
@if ($version['number'])
    <span class="rb-sep" aria-hidden="true">·</span>
    <a href="{{ $base.'/'.$version['deployment_uuid'] }}" {{ wireNavigate() }} class="rb-link">Deployment #{{ $version['number'] }}</a>
@endif
@if ($version['created_at'])
    <span class="rb-sep" aria-hidden="true">·</span>
    <span title="{{ $version['created_at'] }}">{{ $version['source'] === 'registry' ? 'Deployed' : 'Built' }} {{ \Illuminate\Support\Carbon::parse($version['created_at'])->diffForHumans() }}</span>
@endif
