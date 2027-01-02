@php($to = fn (string $button) => \Modules\Notifications\Support\NewsIssues::url($issue, $button))
Dear {!! $name !!},

Happy New Year!

Thank you for being among the early members of {!! brand('name') !!}. As we welcome 2027, we wish you a year filled with meaningful discoveries, inspiring collaborations, supportive academic communities, and success in all that you do.

A GROWING GLOBAL COMMUNITY
We are delighted to be building a community of scholars across borders, disciplines and institutions: {{ number_format($numbers['members']) }} members from {{ number_format($numbers['countries']) }} countries.

ADD YOUR MEMBERSHIP TO LINKEDIN
Make your membership visible on your professional profile.
1. Sign in and open "Membership & certificates".
2. Choose "Add credential to LinkedIn". LinkedIn opens in a new window.
3. Check the details and save them on LinkedIn.
{!! $to('linkedin') !!}

TELL YOUR NETWORK
Let your colleagues know that you are a member. We prepare a short announcement and a picture of your certificate. Nothing is posted until you post it yourself.
{!! $to('share') !!}

INVITE A COLLEAGUE
Do you know a researcher, educator or student who would like to join? Share your personal invitation link with them. We never ask you for their e-mail addresses.
{!! $to('invite') !!}

With best wishes for a wonderful year ahead,
The {!! brand('name') !!} Team
{!! brand('tagline') !!}
{!! url('/') !!}

You receive this because you are a member of {!! brand('name') !!}.
Stop news: {!! $stopUrl !!}
{!! brand('name') !!}, {!! $address !!}
