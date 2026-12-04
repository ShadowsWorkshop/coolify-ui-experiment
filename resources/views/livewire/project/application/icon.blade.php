<x-icon-upload :src="$application->icon_path ? application_icon_url($application) : null" glyph="browser-code" span=""
    :can-update="auth()->user()?->can('update', $application)" file-label="Application icon file"
    about="JPG, PNG, or WebP. Coolify crops it to a square. Shown in the breadcrumb, the resource lists and the dashboard instead of the logo." />
