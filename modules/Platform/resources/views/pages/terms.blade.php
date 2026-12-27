@extends('platform::pages._layout')
@section('facts')
<li>One person, one account</li>
<li>You keep ownership of what you add</li>
<li>Decisions can be appealed</li>
@endsection
@section('body')
@if (filled(brand('formal_name')))<p>The formal name of {{ brand('name') }} is <strong>{{ brand('formal_name') }}</strong>.</p>@endif
<h2>Using the network</h2>
<p>You must meet the minimum age shown at registration and give accurate information about yourself. One person, one account. Organization profiles may be managed only by people authorised to represent the organization.</p>
<h2>Your content</h2>
<p>You keep ownership of what you add. You give the network permission to display it according to the visibility settings you choose.</p>
<h2>Not allowed</h2>
<ul>
<li>Impersonating a person or organization, or claiming affiliations, qualifications or roles you do not hold.</li>
<li>Spam, scraping, automated account creation, or attempts to get around privacy settings or security controls.</li>
<li>Harassment, or illegal, defamatory or misleading content.</li>
</ul>
<h2>Membership and verification</h2>
<p>Membership confirms registration with this network. It does not certify academic qualifications, professional licensing, institutional accreditation or research quality. Verification applies only to the specific item marked as verified.</p>
<h2>Suspension</h2>
<p>We may restrict or suspend accounts that break these terms. A suspended account can still sign in and see its own data. Reasons are recorded, and decisions can be appealed.</p>
@endsection
