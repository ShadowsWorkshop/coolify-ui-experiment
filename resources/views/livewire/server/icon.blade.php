<x-icon-upload :src="$server->icon_path ? server_icon_url($server) : null" :can-update="auth()->user()?->can('update', $server)"
    about="JPG, PNG, or WebP. Coolify crops it to a square. Shown in the server tables and on the server cards." file-label="Server icon file" />
