{{-- Under a tunnel / private network configuration (preview): remove the set-up type. --}}
<div class="cx-route-foot" x-show="configured[mode]" x-cloak>
    <button type="button" class="cx-remove" x-on:click="removeRoute()">Remove <span x-text="label()"></span></button>
</div>
