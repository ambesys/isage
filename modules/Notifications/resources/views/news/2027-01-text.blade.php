@php($to = fn (string $button) => \Modules\Notifications\Support\NewsIssues::url($issue, $button))
Dear {!! $name !!},

Happy New Year!

Thank you for being among the early members of {!! brand('name') !!}. As we welcome 2027, we wish you a year filled with meaningful discoveries, inspiring collaborations, supportive academic communities, and success in all that you do.

A GROWING GLOBAL COMMUNITY
We are delighted to be building a community of scholars across borders, disciplines and institutions: {{ number_format($numbers['members']) }} members from {{ number_format($numbers['countries']) }} countries.

YOUR MEMBERSHIP
{!! $fullName !!}@if ($memberId), {!! id_label() !!}: {!! $memberId !!}@endif


Show it on LinkedIn, with a link where anyone can check your certificate. We fill in the details for you.
{!! $to('linkedin') !!}

NEW FOR YOU
- Edit your profile where you see it: use the pencil next to any part.
- Import your record from ORCID, a résumé or LinkedIn's PDF, and check every entry first.
- A new blog with short news about the site.
{!! route('blog.show', 'happy-new-year') !!}

INVITE A COLLEAGUE
Share your personal invitation link with a researcher, educator or student who would like to join. We never ask you for anybody's e-mail address.
{!! $to('invite') !!}

Or share a post with a picture of your certificate. Nothing is posted until you post it yourself.
{!! $to('share') !!}

With best wishes for a wonderful year ahead,
The {!! brand('name') !!} Team
{!! brand('tagline') !!}
{!! url('/') !!}

You receive this because you are a member of {!! brand('name') !!}.
Stop news: {!! $stopUrl !!}
{!! brand('name') !!}, {!! $address !!}
