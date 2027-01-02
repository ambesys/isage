@php($to = fn (string $button) => \Modules\Notifications\Support\NewsIssues::url($issue, $button))
Dear {!! $name !!},

Happy New Year! Thank you for being one of the first members of {!! brand('name') !!}. We wish you a healthy year, good students, kind reviewers and time for the work you care about.

We are now {{ number_format($numbers['members']) }} members from {{ number_format($numbers['countries']) }} countries.

ADD YOUR MEMBERSHIP TO LINKEDIN
1. Sign in and open "Membership & certificates".
2. Choose "Add credential to LinkedIn". LinkedIn opens in a new window.
3. Check the details and save them on LinkedIn.
{!! $to('linkedin') !!}

TELL YOUR NETWORK
"Share a post" on the same page gives you a ready text and a picture of your certificate. Nothing is posted until you post it yourself.
{!! $to('share') !!}

INVITE A COLLEAGUE
You have your own invitation link. Send it to colleagues or students who would like a free academic profile. We never ask you for their addresses.
{!! $to('invite') !!}

With best wishes for 2027,
The {!! brand('name') !!} team

You receive this because you are a member of {!! brand('name') !!}.
Stop news: {!! $stopUrl !!}
{!! brand('name') !!}, {!! $address !!}
