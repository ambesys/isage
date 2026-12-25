@extends('platform::pages._layout')
@section('body')
<p>This policy explains what personal data {{ brand('name') }} processes and the choices you have. Contact: <a href="mailto:{{ settings('contact.public_email') }}">{{ settings('contact.public_email') }}</a>.</p>
<h2>What we collect</h2>
<ul>
<li><strong>Account data:</strong> name, e-mail address, password (stored only as a secure hash), country, academic roles and a confirmation that you meet the minimum age. We do not store your date of birth.</li>
<li><strong>Profile data you add:</strong> headline, biography, photo, affiliations, experience, qualifications, awards, memberships, interests, links and contact details.</li>
<li><strong>Security data:</strong> sign-in times and a one-way hash of IP addresses, used to protect accounts and prevent abuse.</li>
<li><strong>Consent records:</strong> which version of the terms and privacy policy you accepted, and when.</li>
</ul>
<h2>Who can see your data</h2>
<p>You choose, for each profile section, whether it is public, visible to members, visible to connections, or private. Your account e-mail address, messages and verification documents are never public. Contact details are private by default.</p>
<h2>Search engines</h2>
<p>Your profile is excluded from search engines unless you opt in under Settings → Privacy.</p>
<h2>Your rights</h2>
<p>You can view and correct your data at any time. Data export and account deletion requests will be available in your settings. Until then, you can request them through the <a href="{{ route('contact') }}">contact form</a>.</p>
<h2>Retention</h2>
<p>Verification documents are deleted after review. Audit records keep only identifiers, never your name or e-mail, so they remain meaningful after an account is deleted.</p>
<h2>Cookies</h2>
<p>We use only the cookies needed to keep you signed in and protect forms. There are no advertising or tracking cookies.</p>
@endsection
