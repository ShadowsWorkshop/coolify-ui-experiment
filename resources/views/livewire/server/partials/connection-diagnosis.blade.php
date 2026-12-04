{{-- Cause and fix of a failed check (inside its hop). --}}
<div class="cx-diag">
    <div class="cx-diag-title" x-text="fill(failure().title)"></div>
    <p x-show="failure().text" x-text="fill(failure().text)"></p>
    <p class="cx-diag-message" x-show="failure().message" x-text="failure().message"></p>
    <template x-if="failure().cmd">
        <div class="cx-cmd">
            <code x-text="fill(failure().cmd)"></code>
            <button type="button" x-data="copyButton" x-on:click="copy(fill(failure().cmd))" aria-label="Copy the command">
                <x-reicon name="copy" class="size-3.5" x-show="!copied" /><x-reicon name="check" class="size-3.5" x-cloak x-show="copied" />
            </button>
        </div>
    </template>
    <div class="cx-diag-actions">
        <template x-if="failure().field">
            <button type="button" x-on:click="goToField(failure().field)"><span x-text="failure().fieldLabel"></span> →</button>
        </template>
        <template x-if="failure().link === 'security'">
            <a href="#server-host-key-section">Review the host key →</a>
        </template>
    </div>
</div>
