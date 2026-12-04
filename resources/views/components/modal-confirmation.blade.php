{{-- Destructive action with steps: pick actions (checkboxes), type the name, then the password. Renders <x-ui.dialog.panel> (docs/ui/overlays.md). --}}
@props([
    'title' => 'Are you sure?',
    'isErrorButton' => false,
    'isHighlightedButton' => false,
    'buttonTitle' => 'Confirm Action',
    'buttonFullWidth' => false,
    'customButton' => null,
    'disabled' => false,
    'disabledTooltip' => null,
    'authDisabled' => false,
    'dispatchAction' => false,
    'submitAction' => 'delete',
    'content' => null,
    'checkboxes' => [],
    'actions' => [],
    'warningMessage' => null,
    'confirmWithText' => true,
    'confirmationText' => 'Confirm Deletion',
    'confirmationLabel' => 'Please confirm the execution of the actions by entering the Name below',
    'shortConfirmationLabel' => 'Name',
    'confirmWithPassword' => true,
    'step1ButtonText' => 'Continue',
    'step2ButtonText' => 'Continue',
    'step3ButtonText' => 'Confirm',
    'dispatchEvent' => false,
    'dispatchEventType' => 'success',
    'dispatchEventMessage' => '',
    'ignoreWire' => true,
    'temporaryDisableTwoStepConfirmation' => false,
    // Accepted so that callers' canGate/canResource are not rendered as HTML attributes (the model would leak as JSON).
    'canGate' => null,
    'canResource' => null,
])

@php
    use App\Models\InstanceSettings;
    use Illuminate\View\ComponentSlot;
    // Global setting to disable ALL two-step confirmation (text + password)
    $disableTwoStepConfirmation = data_get(InstanceSettings::get(), 'disable_two_step_confirmation');
    // Skip ONLY the password step (disabled globally, OAuth users, users without a password, or recently confirmed)
    $skipPasswordConfirmation = shouldSkipPasswordConfirmation();
    if ($temporaryDisableTwoStepConfirmation) {
        $disableTwoStepConfirmation = false;
        // Password confirmation requirement is not affected by temporary two-step disable
    }
    // When password step is skipped, Step 2 becomes final - change button text from "Continue" to "Confirm"
    $effectiveStep2ButtonText = ($skipPasswordConfirmation && $step2ButtonText === 'Continue') ? 'Confirm' : $step2ButtonText;
    // Prefer a rich HTML button title when callers pass <x-slot:button-title> (ComponentSlot).
    $resolvedButtonTitle = $buttonTitle instanceof ComponentSlot ? $buttonTitle : $buttonTitle;
    // Show a loading state on the trigger button while the submit action runs (needs Livewire updates, so not with wire:ignore).
    $triggerWireTarget = $ignoreWire || $dispatchAction ? '' : $submitAction;
@endphp

<div {{ $attributes }} {{ $ignoreWire ? 'wire:ignore' : '' }} x-data="{
    modalOpen: false,
    step: {{ empty($checkboxes) ? 2 : 1 }},
    initialStep: {{ empty($checkboxes) ? 2 : 1 }},
    finalStep: {{ $confirmWithPassword && !$skipPasswordConfirmation ? 3 : 2 }},
    deleteText: '',
    password: '',
    actions: @js($actions),
    confirmationText: (() => {
        const textarea = document.createElement('textarea');
        textarea.innerHTML = @js($confirmationText);
        return textarea.value;
    })(),
    userConfirmationText: '',
    confirmWithText: @js($confirmWithText && !$disableTwoStepConfirmation),
    confirmWithPassword: @js($confirmWithPassword && !$skipPasswordConfirmation),
    submitAction: @js($submitAction),
    dispatchAction: @js($dispatchAction),
    submitting: false,
    passwordError: '',
    checkboxIds: @js(collect($checkboxes)->pluck('id')->values()->all()),
    selectedActions: @js(collect($checkboxes)->pluck('id')->filter(fn($id) => $this->$id)->values()->all()),
    dispatchEvent: @js($dispatchEvent),
    dispatchEventType: @js($dispatchEventType),
    dispatchEventMessage: @js($dispatchEventMessage),
    disableTwoStepConfirmation: @js($disableTwoStepConfirmation),
    skipPasswordConfirmation: @js($skipPasswordConfirmation),
    // A successful submit already re-rendered the component. Refreshing again
    // after it can hit an ended session, for example after an account deletion.
    resetModal(refresh = true) {
        this.step = this.initialStep;
        this.deleteText = '';
        this.password = '';
        this.submitting = false;
        this.userConfirmationText = '';
        this.selectedActions = @js(collect($checkboxes)->pluck('id')->filter(fn($id) => $this->$id)->values()->all());
        if (refresh) {
            $wire.$refresh();
        }
    },
    step1ButtonText: @js($step1ButtonText),
    step2ButtonText: @js($effectiveStep2ButtonText),
    step3ButtonText: @js($step3ButtonText),
    validatePassword() {
        if (this.confirmWithPassword && !this.password) {
            return 'Password is required.';
        }
        return '';
    },
    submitForm() {
        if (this.confirmWithPassword) {
            this.passwordError = this.validatePassword();
            if (this.passwordError) {
                return Promise.resolve(this.passwordError);
            }
        }
        // The checkboxes are not bound with wire:model, so send their state with the call.
        // Methods that read the properties (for example stop() with $docker_cleanup) get what the user saw.
        this.checkboxIds.forEach(id => $wire.$set(id, this.selectedActions.includes(id), false));
        if (this.dispatchAction) {
            $wire.dispatch(this.submitAction);
            return Promise.resolve(true);
        }

        const { method: methodName, params } = window.parseModalSubmitAction(this.submitAction);

        // Always pass password parameter (empty string if password confirmation is skipped)
        // This ensures consistent method signature for backend Livewire methods
        params.push(this.confirmWithPassword ? this.password : '');

        // Only pass selectedActions if there are checkboxes with selections
        if (this.selectedActions.length > 0) {
            params.push(this.selectedActions);
        }
        return $wire[methodName](...params)
            .then(result => {
                if (result === true) {
                    return true;
                } else if (typeof result === 'string') {
                    return result;
                }
            });
    },
    setAction(id, checked) {
        this.selectedActions = this.selectedActions.filter(selectedId => selectedId !== id);
        if (checked) {
            this.selectedActions.push(id);
        }
    }
}"
    :class="{ 'z-40': modalOpen }"
    @class([
        // Default to inline-flex so shells with only a programmatic/hidden trigger
        // do not paint a full-width empty block above navigation.
        'relative h-auto max-w-full',
        'flex w-full' => $buttonFullWidth,
        'inline-flex w-auto' => ! $buttonFullWidth,
    ])>
    @if (isset($trigger))
        <div @class([
                'max-w-full',
                'flex w-full min-w-0' => $buttonFullWidth,
                'inline-flex' => ! $buttonFullWidth,
            ])
            @click="modalOpen=true">
            {{ $trigger }}
        </div>
    @elseif ($customButton)
        @if ($buttonFullWidth)
            <x-forms.button @click="modalOpen=true" class="w-full">
                {{ $customButton }}
            </x-forms.button>
        @else
            <x-forms.button @click="modalOpen=true">
                {{ $customButton }}
            </x-forms.button>
        @endif
    @else
        @if ($content)
            <div @click="modalOpen=true">
                {{ $content }}
            </div>
        @else
            @if ($disabled)
                @if ($buttonFullWidth)
                    <x-forms.button class="w-full" :isError="$isErrorButton" disabled :authDisabled="$authDisabled" :tooltip="$disabledTooltip" wire:target>
                        {{ $resolvedButtonTitle }}
                    </x-forms.button>
                @else
                    <x-forms.button :isError="$isErrorButton" disabled :authDisabled="$authDisabled" :tooltip="$disabledTooltip" wire:target>
                        {{ $resolvedButtonTitle }}
                    </x-forms.button>
                @endif
            @elseif ($isErrorButton)
                @if ($buttonFullWidth)
                    <x-forms.button class="w-full" isError @click="modalOpen=true" wire:target="{{ $triggerWireTarget }}">
                        {{ $resolvedButtonTitle }}
                    </x-forms.button>
                @else
                    <x-forms.button isError @click="modalOpen=true" wire:target="{{ $triggerWireTarget }}">
                        {{ $resolvedButtonTitle }}
                    </x-forms.button>
                @endif
            @elseif($isHighlightedButton)
                @if ($buttonFullWidth)
                    <x-forms.button @click="modalOpen=true" class="flex gap-2 w-full" isHighlighted wire:target="{{ $triggerWireTarget }}">
                        {{ $resolvedButtonTitle }}
                    </x-forms.button>
                @else
                    <x-forms.button @click="modalOpen=true" class="flex gap-2" isHighlighted wire:target="{{ $triggerWireTarget }}">
                        {{ $resolvedButtonTitle }}
                    </x-forms.button>
                @endif
            @else
                @if ($buttonFullWidth)
                    <x-forms.button @click="modalOpen=true" class="flex gap-2 w-full" wire:target="{{ $triggerWireTarget }}">
                        {{ $resolvedButtonTitle }}
                    </x-forms.button>
                @else
                    <x-forms.button @click="modalOpen=true" class="flex gap-2" wire:target="{{ $triggerWireTarget }}">
                        {{ $resolvedButtonTitle }}
                    </x-forms.button>
                @endif
            @endif
        @endif
    @endif
    <x-ui.dialog.panel show="modalOpen" close="modalOpen = false; resetModal()" :title="$title" size="auto"
        panel-class="lg:min-w-[36rem] lg:max-w-2xl">
        <x-slot:media>
            <span class="ui-dialog-media" data-tone="danger"><x-reicon name="alert-triangle" class="size-4" /></span>
        </x-slot:media>
        @if (!empty($checkboxes))
            <!-- Step 1: Select actions -->
            <div x-show="step === 1">
                @foreach ($checkboxes as $index => $checkbox)
                    <div class="flex justify-between items-center mb-2">
                        <x-forms.checkbox fullWidth :label="$checkbox['label']" :id="$checkbox['id']"
                            :domValue="$checkbox['id']" autocomplete="off"
                            x-on:change="setAction('{{ $checkbox['id'] }}', $event.target.checked)" :checked="$this->{$checkbox['id']}"
                            x-bind:checked="selectedActions.includes('{{ $checkbox['id'] }}')" />
                    </div>
                @endforeach

                <div class="ui-dialog-actions">
                    <x-forms.button @click="step++" class="w-auto" isError>
                        <span x-text="step1ButtonText"></span>
                    </x-forms.button>
                </div>
            </div>
        @endif

        <!-- Step 2: Confirm deletion -->
        <div x-show="step === 2">
            <x-ui.notice tone="error" title="Warning" class="mb-4">
                {!! $warningMessage ?: 'This operation is permanent and cannot be undone. Please think again before proceeding!' !!}
            </x-ui.notice>
            <div class="ui-confirm-label mb-2!">The following actions will be performed:</div>
            <ul class="ui-confirm-list">
                @foreach ($actions as $action)
                    <li>
                        <span class="shrink-0" aria-hidden="true">-</span>
                        <span>{{ $action }}</span>
                    </li>
                @endforeach
                @foreach ($checkboxes as $checkbox)
                    <template x-if="selectedActions.includes('{{ $checkbox['id'] }}')">
                        <li>
                            <span class="shrink-0" aria-hidden="true">-</span>
                            <span>{{ $checkbox['label'] }}</span>
                        </li>
                    </template>
                    @if (isset($checkbox['default_warning']))
                        <template x-if="!selectedActions.includes('{{ $checkbox['id'] }}')">
                            <li>
                                <span class="shrink-0" aria-hidden="true">-</span>
                                <span>{{ $checkbox['default_warning'] }}</span>
                            </li>
                        </template>
                    @endif
                @endforeach
            </ul>
            @if (!$disableTwoStepConfirmation)
                @if ($confirmWithText)
                    <div class="mb-4">
                        <h4 class="mb-1 text-[12px] font-semibold">Confirm actions</h4>
                        <p class="ui-confirm-hint">{{ $confirmationLabel }}</p>
                        <div class="relative mb-2" x-data="{ decodedText: confirmationText }">
                            <x-ui.input readonly x-model="decodedText" copy="decodedText" />
                        </div>

                        <label for="userConfirmationText"
                            class="ui-confirm-label mt-4">
                            {{ $shortConfirmationLabel }}
                        </label>
                        <x-ui.input x-model="userConfirmationText" class="w-full" />
                    </div>
                @endif
            @endif

            <div class="ui-dialog-actions">
                @if (!empty($checkboxes))
                    <x-forms.button @click="step--">
                        Back
                    </x-forms.button>
                @else
                    <x-forms.button @click="modalOpen = false; resetModal()">
                        Cancel
                    </x-forms.button>
                @endif
                <x-forms.button
                    :showLoadingIndicator="false"
                    x-bind:disabled="submitting || (!disableTwoStepConfirmation && confirmWithText && userConfirmationText !==
                        confirmationText)"
                    class="w-auto" isError
                    @click="
                        if (dispatchEvent) {
                            modalOpen = false;
                            $nextTick(() => $wire.dispatch(dispatchEventType, dispatchEventMessage));
                        }
                        if (confirmWithPassword && !skipPasswordConfirmation) {
                            step++;
                        } else {
                            submitting = true;
                            modalOpen = false;
                            $nextTick(() => {
                                submitForm().then((result) => {
                                    submitting = false;
                                    resetModal(result !== true);
                                }).catch(() => {
                                    submitting = false;
                                    modalOpen = true;
                                });
                            });
                        }
                    ">
                    <x-ui.progress variant="spinner" size="sm" inline x-show="submitting" x-cloak />
                    <span x-text="step2ButtonText"></span>
                </x-forms.button>
            </div>
        </div>

        <!-- Step 3: Password confirmation -->
        @if (!$skipPasswordConfirmation)
            <div x-show="step === 3 && confirmWithPassword">
                <x-ui.notice tone="error" title="Final Confirmation" class="mb-4">
                    Please enter your password to confirm this destructive action.
                </x-ui.notice>
                <div class="flex flex-col gap-2 mb-4">
                    @php
                        $passwordConfirm = Str::uuid();
                    @endphp
                    <label for="password-confirm-{{ $passwordConfirm }}"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                        Your Password
                    </label>
                    {{-- Add the field when this step shows: password managers do not detect a hidden field that becomes visible. --}}
                    <template x-if="step === 3">
                        <form @submit.prevent="false" @keydown.enter.prevent>
                            <input type="text" name="username" autocomplete="username"
                                value="{{ auth()->user()->email }}" style="display: none;">
                            <x-ui.input type="password" id="password-confirm-{{ $passwordConfirm }}"
                                x-model="password" x-init="$nextTick(() => $el.focus())"
                                placeholder="Enter your password" autocomplete="current-password" />
                        </form>
                    </template>
                    <p x-show="passwordError" x-text="passwordError" class="mt-1 text-sm text-red-500">
                    </p>
                    @error('password')
                        <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div class="ui-dialog-actions">
                    <x-forms.button @click="step--">
                        Back
                    </x-forms.button>
                    <x-forms.button :showLoadingIndicator="false"
                        x-bind:disabled="!password || submitting" class="w-auto" isError
                        @click="
                        if (dispatchEvent) {
                            $wire.dispatch(dispatchEventType, dispatchEventMessage);
                        }
                        submitting = true;
                        modalOpen = false;
                        $nextTick(() => {
                            submitForm().then((result) => {
                                submitting = false;
                                if (result === true) {
                                    resetModal(false);
                                } else {
                                    modalOpen = true;
                                    passwordError = result;
                                    password = '';
                                }
                            }).catch(() => {
                                submitting = false;
                                modalOpen = true;
                            });
                        });
                        ">
                        <x-ui.progress variant="spinner" size="sm" inline x-show="submitting" x-cloak />
                        <span x-text="step3ButtonText"></span>
                    </x-forms.button>
                </div>
            </div>
        @endif
    </x-ui.dialog.panel>
</div>
