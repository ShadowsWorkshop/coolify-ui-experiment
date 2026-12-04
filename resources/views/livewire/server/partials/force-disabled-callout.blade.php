{{-- The cause here and the short one on the server cards and tables (Server::disabledCause()) must agree. --}}
@if ($server->canBeReEnabled())
    <x-ui.notice tone="danger" title="Server disabled" class="mb-4">
        Coolify disabled this server because it was unreachable for more than 7 days. Coolify does not connect to it.
        Correct the connection settings, then click <strong>Validate connection</strong>. When the connection works,
        the server is enabled again.
    </x-ui.notice>
@endif
