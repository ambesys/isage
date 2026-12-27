@extends('platform::pages._layout')
@section('facts')
<li>You choose who sees each profile section</li>
<li>Not in search engines unless you opt in</li>
<li>No advertising or tracking cookies</li>
<li>We never show IP addresses</li>
@endsection
@section('body')
<p>This policy explains what personal data {{ brand('name') }} processes and the choices you have. Contact: <a href="mailto:{{ settings('contact.public_email') }}">{{ settings('contact.public_email') }}</a>.</p>
@if (filled(brand('formal_name')))<p>The formal name of {{ brand('name') }} is <strong>{{ brand('formal_name') }}</strong>.</p>@endif
<h2>What we collect</h2>
<ul>
<li><strong>Account data:</strong> name, e-mail address, password (stored only as a secure hash), country, academic roles and a confirmation that you meet the minimum age. We do not store your date of birth.</li>
<li><strong>Profile data you add:</strong> headline, biography, photo, affiliations, experience, qualifications, awards, memberships, interests, links and contact details.</li>
<li><strong>Security data:</strong> sign-in times and IP addresses, used only to protect accounts and prevent abuse. Our web server logs hold full IP addresses. Everywhere else we keep only a keyed one-way code made from the address, never the address itself. We do not show IP addresses to anyone or use them to find your city.</li>
<li><strong>Consent records:</strong> which version of the terms and privacy policy you accepted, and when. The IP address is kept only as a keyed one-way code.</li>
</ul>
<h2>Who can see your data</h2>
<p>You choose, for each profile section, whether it is public, visible to members, visible to connections, or private. Your account e-mail address, messages and verification documents are never public. Contact details are private by default.</p>
<p>Active members can be found in the <x-directory-link to="/researchers">researchers</x-directory-link> and <x-directory-link to="/educators">educators</x-directory-link> directories, unless their profile is private. Members-only profiles and sections can be found only by signed-in members. You can leave the directories under Settings → Privacy. Signed-in members can find you as a reviewer or expert only if you choose that there. Other profiles can show yours as related, for example because you share a subject. Visitors see it there only if you allow search engines. Publications you list can be found in the <x-directory-link to="/publications">publications</x-directory-link> directory by anyone who may see them on your profile. Search engines are told not to list the member and publication directories.</p>
<p>You can block another member. While signed in, neither of you then sees the other. We store who you blocked and when, show this list only to you, and do not tell the other member. Your public profile stays visible to anyone who is not signed in.</p>
<p>You can follow members, organizations and journals. A member sees that you follow them, unless your profile is hidden from them. Organizations do not see who follows them. Nobody else sees whom you follow, who follows you or how many.</p>
<p>You can ask another member to connect. They see your name, your profile and the reason you chose. If they accept, you both see the profile sections that the other shows to connections. Nobody else sees that you are connected. If a member declines your request or removes you, we do not tell you that they did. We delete requests after 90 days. You can turn off connection requests in your privacy settings.</p>
<p>You can post a collaboration request if you are 18 or over. We store your text and when you confirmed your age. You choose whether everyone or only signed-in members see the request, together with your name and headline. We ask search engines not to list these pages. Our staff read your first request before it appears, and others if needed. We delete a request and its replies a year after it ended, and earlier if you delete it yourself.</p>
<p>If you reply to a request, only its author reads your message. Our staff read it if the author reports it. If the author accepts, you and the author see each other's e-mail address. We tell both of you before.</p>
<p>You can report a member to our staff. We store your report, your name and what the profile showed at that time. Only staff see them. We never tell the member who reported them, and tell them about the report only if we act on it. If we warn a member, hide a profile or suspend an account, we store the decision, the reason and any appeal. We delete closed cases after two years, unless the profile is still hidden or the account is still suspended. If you delete your account, we delete the cases about you and remove your name from the reports you sent.</p>
<p>We count how often your profile is opened and show the total only to you. We keep one total per day for a year, and never record who looked.</p>
<h2>Authors of publications</h2>
<p>When a member adds a publication, we store its public details from Crossref or DataCite. They include the names of all authors, and their ORCID iD if the publisher gave one. If a publication has no DOI, the member types these details, including the names of the other authors. We do not make a profile for anyone from this. If you are an author and want something corrected, use the <a href="{{ route('contact') }}">contact form</a>.</p>
<h2>Looking up journals, companies and publications</h2>
<p>When you look up a journal, a company or a publication, our server sends the number or name you typed to Crossref, DataCite, OpenAlex or GLEIF. It does not send your name, account or IP address. If you ask us to find your publications, we send the ORCID iD on your profile to OpenAlex.</p>
<h2>Search engines</h2>
<p>Your profile is excluded from search engines unless you opt in under Settings → Privacy. If you do, they see only what visitors see. A page about a publication may be listed only if one of its authors is confirmed and every member shown on it opted in.</p>
<p>@if (settings('seo.allow_ai_training'))Companies that train AI models may collect the pages that search engines may list.@else We ask companies that train AI models not to collect any page. This relies on them respecting our request.@endif</p>
<h2>Your rights</h2>
<p>You can view and correct your data at any time. Data export and account deletion requests will be available in your settings. Until then, you can request them through the <a href="{{ route('contact') }}">contact form</a>.</p>
<h2>Retention</h2>
<p>Verification documents are deleted after review. Audit records keep only identifiers, never your name or e-mail, so they remain meaningful after an account is deleted.</p>
<p>Web server logs are deleted after 30 days. The one-way codes made from IP addresses are deleted after 90 days, including those in audit and consent records. When someone checks an ID on the verification page, we keep a record of that check for 90 days: the membership or certificate it matched, the result, and a one-way code made from the visitor's IP address. Backups can hold them for up to 35 days longer. The date and policy version of your consent are kept.</p>
<h2>Cookies</h2>
<p>We use only the cookies needed to keep you signed in and protect forms. There are no advertising or tracking cookies.</p>
@endsection
