{{-- Forms: field, input, textarea, select, checkbox, radio, switch, segmented, number, slider, tag input, date picker, color, file upload, form. Owned by the forms group. --}}
@php
    $servers = [
        ['value' => 'alpha', 'label' => 'Alpha', 'dot' => 'success', 'state' => 'running'],
        ['value' => 'beta', 'label' => 'Beta', 'dot' => 'warning', 'state' => 'degraded'],
        ['value' => 'gamma', 'label' => 'Gamma', 'dot' => 'error', 'state' => 'unreachable', 'disabled' => true],
        ['value' => 'delta', 'label' => 'Delta', 'description' => 'Build server in Frankfurt'],
    ];
    $grouped = [
        ['value' => 'h-git', 'label' => 'Git', 'header' => true],
        ['value' => 'github', 'label' => 'GitHub'],
        ['value' => 'gitlab', 'label' => 'GitLab'],
        ['value' => 'h-registry', 'label' => 'Registry', 'header' => true],
        ['value' => 'docker', 'label' => 'Docker Hub'],
        ['value' => 'ghcr', 'label' => 'GHCR'],
    ];
@endphp

<section id="ui-forms" class="flex flex-col gap-2">
    <x-ui.section title="Forms" description="Field, input, textarea, select, checkbox, radio, switch, segmented, number, slider, tag input, date picker, color, file upload, form." />

    {{-- Field --}}
    <x-ui.section title="Field" description="x-ui.field">
        <div class="flex flex-col gap-3">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-ui.field label="Label only" for="cat-field-1">
                <x-ui.input id="cat-field-1" placeholder="Placeholder" />
            </x-ui.field>
            <x-ui.field label="Required with helper" for="cat-field-2" required helper="Shown as a tooltip next to the label.">
                <x-ui.input id="cat-field-2" value="coolify.io" />
            </x-ui.field>
            <x-ui.field label="Description" for="cat-field-3" description="Text under the control, for every screen.">
                <x-ui.input id="cat-field-3" />
            </x-ui.field>
            <x-ui.field label="Error" for="cat-field-4" error="The domain must be a valid URL.">
                <x-ui.input id="cat-field-4" value="not a url" invalid aria-describedby="cat-field-4-error" />
            </x-ui.field>
            <x-ui.field label="Error with link" for="cat-field-5"
                error="Private IP addresses are not allowed. Configure allowed internal targets: {{ url('/settings/advanced') }}">
                <x-ui.input id="cat-field-5" value="10.0.0.1" invalid />
            </x-ui.field>
            <x-ui.field label="Group" group helper="A label for a group of controls (role=group).">
                <x-ui.segmented aria-label="Group demo" value="a"
                    :options="[['value' => 'a', 'label' => 'One'], ['value' => 'b', 'label' => 'Two']]" />
            </x-ui.field>
        </div>
        </div>
    </x-ui.section>

    {{-- Input --}}
    <x-ui.section title="Input" description="x-ui.input, x-forms.input">
        <div class="flex flex-col gap-3">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-ui.field label="Text" for="cat-input-1"><x-ui.input id="cat-input-1" placeholder="app.example.com" /></x-ui.field>
            <x-ui.field label="Prefix" for="cat-input-2"><x-ui.input id="cat-input-2" prefix="https://" placeholder="app.example.com" /></x-ui.field>
            <x-ui.field label="Suffix" for="cat-input-3"><x-ui.input id="cat-input-3" suffix="MB" value="512" /></x-ui.field>
            <x-ui.field label="Icon" for="cat-input-4"><x-ui.input id="cat-input-4" type="search" icon="search" placeholder="Search" /></x-ui.field>
            <x-ui.field label="Password (reveal + copy)" for="cat-input-5"><x-ui.input id="cat-input-5" type="password" value="s3cret-value" copy /></x-ui.field>
            <x-ui.field label="Copy" for="cat-input-6"><x-ui.input id="cat-input-6" value="postgres://user@db:5432/app" readonly :lock="false" copy /></x-ui.field>
            <x-ui.field label="Read-only (locked)" for="cat-input-7" readonly><x-ui.input id="cat-input-7" value="Set by the server" readonly /></x-ui.field>
            <x-ui.field label="Disabled" for="cat-input-8" disabled><x-ui.input id="cat-input-8" value="No permission" disabled /></x-ui.field>
            <x-ui.field label="Loading"><x-ui.input loading loading-text="Loading branches..." /></x-ui.field>
            <x-ui.field label="Prefix, read-only" for="cat-input-9"><x-ui.input id="cat-input-9" prefix="https://" value="coolify.io" readonly /></x-ui.field>
            <x-forms.input id="catalogLegacyName" label="x-forms.input" helper="The legacy API renders the same parts." placeholder="name" required />
            <x-forms.input id="catalogLegacyPassword" type="password" label="x-forms.input password" value="hunter2" />
        </div>
        </div>
    </x-ui.section>

    {{-- Textarea --}}
    <x-ui.section title="Textarea" description="x-ui.textarea, x-forms.textarea">
        <div class="flex flex-col gap-3">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-ui.field label="Default" for="cat-textarea-1"><x-ui.textarea id="cat-textarea-1" rows="3" placeholder="Notes" /></x-ui.field>
            <x-ui.field label="Counter + autosize" for="cat-textarea-2"><x-ui.textarea id="cat-textarea-2" maxlength="120" counter autosize value="Grows with the text." /></x-ui.field>
            <x-ui.field label="Monospace, Tab inserts spaces" for="cat-textarea-3"><x-ui.textarea id="cat-textarea-3" rows="3" monospace allow-tab :value="'services:'.PHP_EOL.'  app:'" /></x-ui.field>
            <x-ui.field label="Password" for="cat-textarea-4"><x-ui.textarea id="cat-textarea-4" type="password" value="-----BEGIN KEY-----" /></x-ui.field>
            <x-ui.field label="Read-only" for="cat-textarea-5" readonly><x-ui.textarea id="cat-textarea-5" rows="2" readonly value="Set elsewhere" /></x-ui.field>
            <x-ui.field label="Error" for="cat-textarea-6" error="This field is required."><x-ui.textarea id="cat-textarea-6" rows="2" invalid /></x-ui.field>
        </div>
        </div>
    </x-ui.section>

    {{-- Select --}}
    <x-ui.section title="Select" description="x-ui.select, x-forms.listbox">
        <div class="flex flex-col gap-3">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-ui.select id="cat-select-1" label="Single" :wire="false" value="alpha" :options="$servers" />
            <x-ui.select id="cat-select-2" label="Placeholder" :wire="false" :options="$servers" placeholder="Pick a server" helper="Keyboard: arrows, Home / End, type to jump." />
            <x-ui.select id="cat-select-3" label="Searchable" :wire="false" :options="$servers" searchable search-placeholder="Search servers" />
            <x-ui.select id="cat-select-4" label="Multiple" :wire="false" :value="['alpha', 'delta']" multiple :options="$servers" />
            <x-ui.select id="cat-select-5" label="Groups, custom value" :wire="false" :options="$grouped" searchable allow-custom />
            <x-ui.select id="cat-select-6" label="Disabled" :wire="false" value="beta" disabled :options="$servers" />
            <x-ui.select id="cat-select-7" label="Empty" :wire="false" :options="[]" />
            <x-forms.listbox id="cat-select-8" label="x-forms.listbox" :wire="false" value="github" required :options="$grouped" />
        </div>
        </div>
    </x-ui.section>

    {{-- Checkbox --}}
    <x-ui.section title="Checkbox" description="x-ui.checkbox, x-forms.checkbox">
        <div class="flex flex-col gap-3">
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="flex flex-col gap-2">
                <x-ui.checkbox id="cat-check-1" label="Unchecked" />
                <x-ui.checkbox id="cat-check-2" label="Checked" checked />
                <x-ui.checkbox id="cat-check-3" label="Indeterminate" indeterminate />
                <x-ui.checkbox id="cat-check-4" label="With description" description="A second line in the muted color." checked />
                <x-ui.checkbox id="cat-check-5" label="Disabled" disabled checked />
                <x-ui.checkbox id="cat-check-6" aria-label="Bare checkbox (table select column)" />
            </div>
            <div class="flex flex-col">
                <x-ui.checkbox id="cat-check-7" variant="row" label="Row variant" helper="Settings rows: text left, box right." checked />
                <x-ui.checkbox id="cat-check-8" variant="row" label="Row, disabled" disabled />
                <x-forms.checkbox id="catalogLegacyCheckbox" label="x-forms.checkbox" helper="Legacy API, same parts." checked />
            </div>
        </div>
        </div>
    </x-ui.section>

    {{-- Radio group --}}
    <x-ui.section title="Radio group" description="x-ui.radio-group">
        <div class="flex flex-col gap-3">
        <div class="grid gap-6 sm:grid-cols-3">
            <x-ui.field label="Stacked" group>
                <x-ui.radio-group name="cat-radio-1" value="docker" :options="[
                    ['value' => 'nixpacks', 'label' => 'Nixpacks'],
                    ['value' => 'docker', 'label' => 'Dockerfile', 'description' => 'Build from the Dockerfile in the repository.'],
                    ['value' => 'static', 'label' => 'Static', 'disabled' => true],
                ]" />
            </x-ui.field>
            <x-ui.field label="Inline" group>
                <x-ui.radio-group name="cat-radio-2" inline value="monthly" :options="[
                    ['value' => 'monthly', 'label' => 'Monthly'],
                    ['value' => 'yearly', 'label' => 'Yearly'],
                ]" />
            </x-ui.field>
            <x-ui.field label="Cards" group class="sm:col-span-3">
                <x-ui.radio-group name="cat-radio-3" variant="card" inline value="email" :options="[
                    ['value' => 'email', 'label' => 'Email', 'description' => 'Send to the team members.'],
                    ['value' => 'discord', 'label' => 'Discord', 'description' => 'Post to a channel webhook.'],
                    ['value' => 'slack', 'label' => 'Slack', 'description' => 'Not configured.', 'disabled' => true],
                ]" />
            </x-ui.field>
        </div>
        </div>
    </x-ui.section>

    {{-- Switch --}}
    <x-ui.section title="Switch" description="x-ui.switch">
        <div class="flex flex-col gap-3">
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="flex flex-col gap-3">
                <x-ui.switch id="cat-switch-1" label="Off" />
                <x-ui.switch id="cat-switch-2" label="On" checked />
                <x-ui.switch id="cat-switch-3" label="With description" description="Applies at once." checked />
                <x-ui.switch id="cat-switch-4" label="Disabled" disabled checked />
            </div>
            <div class="flex flex-col">
                <x-ui.switch id="cat-switch-5" variant="row" label="Row variant" helper="Text left, track right." checked />
                <x-ui.switch id="cat-switch-6" variant="row" label="Row, off" />
            </div>
        </div>
        </div>
    </x-ui.section>

    {{-- Segmented --}}
    <x-ui.section title="Segmented" description="x-ui.segmented">
        <div class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-4">
            <x-ui.segmented aria-label="Range" value="24h" :options="[
                ['value' => '1h', 'label' => '1h'], ['value' => '24h', 'label' => '24h'], ['value' => '7d', 'label' => '7d'],
            ]" />
            <x-ui.segmented aria-label="Fix state" value="fixed" :options="[
                ['value' => 'fixed', 'label' => 'Fixed by an update', 'count' => 5], ['value' => 'none', 'label' => 'No fix yet', 'count' => 12],
            ]" />
            <x-ui.segmented aria-label="View" value="grid" :options="[
                ['value' => 'grid', 'label' => 'Grid', 'icon' => 'grid', 'iconOnly' => true],
                ['value' => 'list', 'label' => 'List', 'icon' => 'unordered-list', 'iconOnly' => true],
            ]" />
            <x-ui.segmented aria-label="Small" size="sm" value="a" :options="[
                ['value' => 'a', 'label' => 'Logs'], ['value' => 'b', 'label' => 'Events'], ['value' => 'c', 'label' => 'Off', 'disabled' => true],
            ]" />
        </div>
        </div>
    </x-ui.section>

    {{-- Number, slider --}}
    <x-ui.section title="Number, slider" description="x-ui.number, x-ui.slider">
        <div class="flex flex-col gap-3">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-ui.field label="Number" for="cat-number-1"><x-ui.number id="cat-number-1" value="3" min="0" max="10" /></x-ui.field>
            <x-ui.field label="Suffix and step" for="cat-number-2"><x-ui.number id="cat-number-2" value="512" step="128" min="0" suffix="MB" /></x-ui.field>
            <x-ui.field label="Disabled" for="cat-number-3" disabled><x-ui.number id="cat-number-3" value="1" disabled /></x-ui.field>
            <x-ui.slider label="Replicas" :value="3" :min="1" :max="10" :marks="[1, 5, 10]" />
            <x-ui.slider label="CPU limit" :value="50" suffix="%" :marks="[['value' => 0, 'label' => '0%'], ['value' => 50, 'label' => '50%'], ['value' => 100, 'label' => '100%']]" />
            <x-ui.slider label="Disabled" :value="30" disabled />
        </div>
        </div>
    </x-ui.section>

    {{-- Tag input --}}
    <x-ui.section title="Tag input" description="x-ui.tag-input">
        <div class="flex flex-col gap-3">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-ui.field label="Domains" for="cat-tags-1" description="Enter, comma or paste a list.">
                <x-ui.tag-input id="cat-tags-1" :value="['app.example.com', 'www.example.com']" placeholder="Add a domain" />
            </x-ui.field>
            <x-ui.field label="Suggestions" for="cat-tags-2">
                <x-ui.tag-input id="cat-tags-2" placeholder="Add people" :suggest="[
                    ['value' => 'andras@coollabs.io', 'label' => 'Andras', 'detail' => 'andras@coollabs.io'],
                    ['value' => 'team@coollabs.io', 'label' => 'Team', 'detail' => 'team@coollabs.io'],
                ]" />
            </x-ui.field>
            <x-ui.field label="Disabled" for="cat-tags-3" disabled>
                <x-ui.tag-input id="cat-tags-3" :value="['production']" disabled />
            </x-ui.field>
        </div>
        </div>
    </x-ui.section>

    {{-- Date picker, color --}}
    <x-ui.section title="Date picker, color" description="x-ui.date-picker, x-ui.color">
        <div class="flex flex-col gap-3">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-ui.field label="Date" for="cat-date-1"><x-ui.date-picker id="cat-date-1" value="2026-11-10" /></x-ui.field>
            <x-ui.field label="Empty, with min" for="cat-date-2" description="Days before today cannot be picked.">
                <x-ui.date-picker id="cat-date-2" :min="now()->toDateString()" />
            </x-ui.field>
            <x-ui.field label="Disabled" for="cat-date-3" disabled><x-ui.date-picker id="cat-date-3" value="2026-01-01" disabled /></x-ui.field>
            <x-ui.field label="Color" for="cat-color-1"><x-ui.color id="cat-color-1" value="#6b16ed" /></x-ui.field>
            <x-ui.field label="Empty color" for="cat-color-2"><x-ui.color id="cat-color-2" /></x-ui.field>
            <x-ui.field label="Disabled" for="cat-color-3" disabled><x-ui.color id="cat-color-3" value="#16a34a" disabled /></x-ui.field>
        </div>
        </div>
    </x-ui.section>

    {{-- File upload --}}
    <x-ui.section title="File upload" description="x-ui.file-upload">
        <div class="flex flex-col gap-3">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-ui.field label="One file" for="cat-file-1"><x-ui.file-upload id="cat-file-1" accept=".env,.json" :max-size="1048576" hint="JSON or .env, up to 1 MB" /></x-ui.field>
            <x-ui.field label="Several files" for="cat-file-2"><x-ui.file-upload id="cat-file-2" multiple /></x-ui.field>
            <x-ui.field label="Error" for="cat-file-3" error="The file must be a ZIP archive."><x-ui.file-upload id="cat-file-3" invalid /></x-ui.field>
        </div>
        </div>
    </x-ui.section>

    {{-- Form layout --}}
    <x-ui.section title="Form layout" description="x-ui.form, x-ui.form.section, x-ui.form.row, x-ui.form.actions">
        <div class="flex flex-col gap-3">
        <x-ui.form onsubmit="return false" class="max-w-3xl">
            <x-ui.form.section title="General" description="Name and domain of the application.">
                <x-ui.form.row columns="2">
                    <x-ui.field label="Name" for="cat-form-1" required><x-ui.input id="cat-form-1" value="coolify-docs" /></x-ui.field>
                    <x-ui.field label="Domain" for="cat-form-2"><x-ui.input id="cat-form-2" prefix="https://" value="coolify.io" /></x-ui.field>
                    <x-ui.field label="Description" for="cat-form-3" data-span="full"><x-ui.textarea id="cat-form-3" rows="2" /></x-ui.field>
                </x-ui.form.row>
            </x-ui.form.section>
            <x-ui.form.section title="Resources">
                <x-ui.form.row columns="3">
                    <x-ui.field label="CPUs" for="cat-form-4"><x-ui.number id="cat-form-4" value="2" min="0" /></x-ui.field>
                    <x-ui.field label="Memory" for="cat-form-5"><x-ui.number id="cat-form-5" value="512" suffix="MB" step="128" /></x-ui.field>
                    <x-ui.select id="cat-form-6" label="Server" :wire="false" value="alpha" :options="$servers" />
                </x-ui.form.row>
            </x-ui.form.section>
            <x-ui.form.actions>
                <button type="button" class="button">Cancel</button>
                <button type="submit" class="button button-highlighted">Save</button>
            </x-ui.form.actions>
        </x-ui.form>
        </div>
    </x-ui.section>
</section>
