<?php

namespace App\Livewire\Server;

/**
 * The Deployments page of a server (/server/{uuid}/deployments): the base domains for new resources and the
 * build limits. It shares the form and the save of the General page (Show), which has the server role.
 */
class Deployments extends Show
{
    public function render()
    {
        return view('livewire.server.deployments');
    }
}
