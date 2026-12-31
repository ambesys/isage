@extends('layouts.auth', ['title' => 'Join as an individual', 'picture' => 'join'])
@section('heading', 'Join as an individual')
@section('intro')
    Three short steps. It is free, and you can complete your academic profile later.
@endsection
@section('form')
    @if ($provenGoogle)
        <div class="mb-8 rounded-md border border-line bg-paper-alt p-4 text-sm">
            <p class="font-semibold">Google confirmed your address: {{ $provenGoogle->email }}</p>
            <p class="mt-1">Check your details and choose your roles. You need no password: from now on you sign in with Google.</p>
            <p class="mt-1">Already a member with another address? <a href="{{ route('login') }}" class="text-brand underline">Sign in</a>, then connect Google under Settings → Account.</p>
        </div>
    @elseif ($google)
        <div class="mb-8 border-b border-line pb-6">
            <x-auth.google-button text="Sign up with Google" />
            <p class="mt-2 text-sm text-ink-muted">Optional. It fills in your name and address, and you do not have to confirm a Gmail address again.</p>
        </div>
    @endif
    @if ($provenOrcid)
        <div class="mb-8 rounded-md border border-line bg-paper-alt p-4 text-sm">
            <p class="font-semibold">Your ORCID iD is confirmed: <span class="font-mono">{{ $provenOrcid }}</span></p>
            <p class="mt-1">No account here uses it yet. Fill in this form, and we connect it to your new account. You need no password: from now on you sign in with ORCID. The iD is shown on your public profile, and you can hide it at any time.</p>
            <p class="mt-1">Already a member? <a href="{{ route('login') }}" class="text-brand underline">Sign in with your e-mail address</a>, then connect ORCID under Settings → Account.</p>
        </div>
    @elseif ($orcid)
        <div class="mb-8 border-b border-line pb-6">
            <a href="{{ route('login.orcid') }}" rel="nofollow" class="btn-secondary w-full py-2.5">Start with ORCID</a>
            <p class="mt-2 text-sm text-ink-muted">Optional. You confirm your ORCID iD first, then fill in this form.</p>
        </div>
    @endif
    <form method="POST" action="{{ route('register.store') }}" class="space-y-10" data-join-steps>
        @csrf
        <div data-steps-progress hidden>
            <p class="text-sm font-medium text-ink-muted" aria-live="polite">Step <span data-step-number>1</span> of 3</p>
            <div class="mt-2 grid grid-cols-3 gap-2" aria-hidden="true">@foreach ([1, 2, 3] as $bar)<span data-step-bar class="h-1.5 rounded-full bg-line"></span>@endforeach</div>
        </div>

        <fieldset class="space-y-5" data-step>
            <legend tabindex="-1" class="outline-none font-serif text-xl font-semibold">1. About you</legend>
            <div class="space-y-1">
                <label for="f-title" class="block text-sm font-medium">Title</label>
                <select id="f-title" name="title" class="block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm sm:w-1/2">
                    <option value="">No title</option>
                    @foreach ($titles as $title)<option @selected(old('title') === $title)>{{ $title }}</option>@endforeach
                </select>
                <p class="text-xs text-ink-subtle">Optional. Shown on your profile. We add it to your certificate and card once we have checked it.</p>
                @error('title')<p class="text-sm text-bad">{{ $message }}</p>@enderror
            </div>
            <p class="text-sm text-ink-muted">Please check your name. It is printed on your certificate, and after you join, changes need our approval.</p>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-form.field name="given_name" label="Given name(s)" :value="$provenGoogle?->givenName" required autocomplete="given-name" />
                <x-form.field name="family_name" label="Family name" :value="$provenGoogle?->familyName" autocomplete="family-name" help="Leave empty if you use a single name." />
            </div>
            <div class="space-y-1">
                <label for="f-country_code" class="block text-sm font-medium">Country<span class="text-bad" aria-hidden="true"> *</span></label>
                <select id="f-country_code" name="country_code" required class="block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm">
                    <option value="">Select a country…</option>
                    @foreach ($countries as $code => $countryName)
                        <option value="{{ $code }}" @selected(old('country_code', $suggestedCountry) === $code)>{{ $countryName }}</option>
                    @endforeach
                </select>
                @if ($suggestedCountry)<p class="text-xs text-ink-subtle">Suggested from your connection. Change it if it is wrong.</p>@endif
                @error('country_code')<p class="text-sm text-bad">{{ $message }}</p>@enderror
            </div>
        </fieldset>

        <fieldset data-step>
            <legend tabindex="-1" class="outline-none font-serif text-xl font-semibold">2. Your role</legend>
            <div class="mt-3 space-y-1">
                <label for="primary_role" class="block text-sm font-medium">What describes you best?<span class="text-bad"> *</span></label>
                <select id="primary_role" name="primary_role" required class="block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm">
                    <option value="">Choose one</option>
                    @foreach ($roleGroups as $group)
                        <optgroup label="{{ $group['label'] }}">
                            @foreach ($group['roles'] as $role)<option value="{{ $role['code'] }}" @selected(old('primary_role') === $role['code'])>{{ $role['name'] }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select>
                @error('primary_role')<p class="text-sm text-bad">{{ $message }}</p>@enderror
                @error('roles')<p class="text-sm text-bad">{{ $message }}</p>@enderror
            </div>
            <details class="mt-3 text-sm" @if (count(old('roles', [])) > 1) open @endif>
                <summary class="cursor-pointer font-medium text-brand">I have other roles too (optional)</summary>
                <div class="mt-3 grid gap-5 sm:grid-cols-2">
                    @foreach ($roleGroups as $group)
                        <div>
                            <p class="eyebrow">{{ $group['label'] }}</p>
                            <ul class="mt-2 space-y-1.5">
                                @foreach ($group['roles'] as $role)
                                    <li><label class="flex items-center gap-2"><input type="checkbox" name="roles[]" value="{{ $role['code'] }}" @checked(in_array($role['code'], old('roles', []), true))> {{ $role['name'] }}</label></li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            </details>
        </fieldset>

        <fieldset class="space-y-5" data-step>
            <legend tabindex="-1" class="outline-none font-serif text-xl font-semibold">3. Your account</legend>
            <x-form.field name="email" label="E-mail" type="email" :value="$provenGoogle?->email" required autocomplete="email" help="We write to you here. It is never shown on your public profile." />
            @if ($provenGoogle || $provenOrcid)
                <p class="text-sm text-ink-muted">You can also set a password later, under Settings → Account.</p>
            @else
            <div>
                <x-form.field name="password" label="Password" type="password" required autocomplete="new-password" help="At least 10 characters, with letters and numbers." />
                <button type="button" data-show-password aria-pressed="false" hidden class="mt-1 text-sm font-medium text-brand underline">Show password</button>
            </div>
            @endif
            <div class="space-y-3">
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="age_confirmed" value="1" required class="mt-1" @checked(old('age_confirmed'))>
                <span>I confirm I am at least {{ settings('policy.min_age') }} years old.</span>
            </label>
            @error('age_confirmed')<p class="text-sm text-bad">{{ $message }}</p>@enderror
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="terms" value="1" required class="mt-1" @checked(old('terms'))>
                <span>I accept the <a href="{{ url('/terms') }}" class="text-brand underline" target="_blank">Terms of Service</a> and have read the <a href="{{ url('/privacy') }}" class="text-brand underline" target="_blank">Privacy Policy</a>.</span>
            </label>
            @error('terms')<p class="text-sm text-bad">{{ $message }}</p>@enderror
            <p class="text-xs text-ink-subtle">Membership confirms registration with this network. It does not certify academic qualifications, professional licensing, institutional accreditation or research quality.</p>
            </div>
        </fieldset>

        <x-form.bot-protection />
        <div class="flex gap-3">
            <button type="button" data-step-back hidden class="btn-secondary px-6 py-3 text-base">Back</button>
            <button type="button" data-step-next hidden class="btn-primary flex-1 py-3 text-base">Continue</button>
            <button type="submit" data-step-submit class="btn-primary flex-1 py-3 text-base">Create my free account</button>
        </div>
    </form>
@endsection
@section('preview')
    <figure>
        <x-art.certificate live class="h-auto w-full drop-shadow-md" />
        <figcaption class="mt-3 text-sm text-ink-muted">This preview stays in your browser. Your certificate confirms membership only.</figcaption>
    </figure>
@endsection
@section('aside')
    <section class="card">
        <h2 class="eyebrow">What you get</h2>
        <ul class="mt-3 list-disc space-y-1.5 pl-5 text-sm text-ink-muted">
            <li>An academic profile with a public address</li>
            <li>Control over who sees each section</li>
            <li>A permanent {{ id_label() }}</li>
            <li>A certificate anyone can check</li>
        </ul>
        <p class="mt-3 text-sm text-ink-muted">Free, now and in the future.</p>
    </section>
    <section class="card">
        <h2 class="text-xl font-semibold">Already a member?</h2>
        <a href="{{ route('login') }}" class="btn-secondary mt-3">Sign in</a>
    </section>
@endsection
