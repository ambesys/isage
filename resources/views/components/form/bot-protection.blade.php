{{-- Honeypot (always) + Cloudflare Turnstile (when configured). --}}
<div aria-hidden="true" style="position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden">
    <label>Leave this field empty <input type="text" name="{{ \Modules\Platform\Services\BotProtection::HONEYPOT_FIELD }}" tabindex="-1" autocomplete="off"></label>
</div>
@php $bots = app(\Modules\Platform\Services\BotProtection::class); @endphp
@if ($bots->enabled())
    <div class="cf-turnstile" data-sitekey="{{ $bots->siteKey() }}"></div>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
@endif
