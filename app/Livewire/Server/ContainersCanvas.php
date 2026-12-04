<?php

namespace App\Livewire\Server;

/**
 * Docker > Containers as a canvas: every container of the server, grouped by who manages it.
 */
class ContainersCanvas extends Canvas
{
    protected function viewPage(): string
    {
        return 'server_containers';
    }
}
