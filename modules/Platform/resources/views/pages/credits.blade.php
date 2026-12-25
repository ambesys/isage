@extends('platform::pages._layout')
@section('body')
<p>Every image on this site is stored on our own servers. This page lists the work of others that we use, with thanks.</p>
<h2>Icons</h2>
<p><a href="https://tabler.io/icons" rel="noopener">Tabler Icons</a> by Paweł Kuna, used under the MIT licence.</p>
<details><summary class="cursor-pointer">Read the licence</summary><pre class="mt-3 whitespace-pre-wrap text-xs">{{ file_get_contents(resource_path('licenses/tabler-icons.txt')) }}</pre></details>
<h2>Photographs</h2>
<p><a href="https://www.pexels.com/photo/close-up-shot-of-a-book-6801054/" rel="noopener">Open book</a> on the About page, by Ahmet Polat, used under the <a href="https://www.pexels.com/license/" rel="noopener">Pexels licence</a>.</p>
<h2>Illustrations</h2>
<p>The other drawings, including the sample certificate, were made for {{ brand('name') }}. The names and IDs in them are not real.</p>
@endsection
