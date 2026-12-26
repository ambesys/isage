@extends('platform::pages._layout')
@section('body')
<p>This page lists the open data and the work of others that we use, with thanks.</p>
<h2>Data sources</h2>
<p>Open registries help us name institutions, journals, companies and publications correctly. We never create a member or a profile from their data. None of them endorses {{ brand('name') }} or is responsible for what we show.</p>
<h3>In use</h3>
<ul>
<li><a href="https://ror.org" rel="noopener">Research Organization Registry (ROR)</a>: names, places and identifiers of institutions. Its data is dedicated to the public domain under <a href="https://creativecommons.org/publicdomain/zero/1.0/" rel="noopener">CC0 1.0</a>. We keep our own copy and check for a new release every month.</li>
<li><a href="https://www.crossref.org" rel="noopener">Crossref</a>: details of publications, found by DOI, and names of journals, found by ISSN. We do not copy abstracts. Crossref treats most of its metadata as facts in the public domain (<a href="https://www.crossref.org/documentation/retrieve-metadata/" rel="noopener">its terms</a>).</li>
<li><a href="https://datacite.org" rel="noopener">DataCite</a>: details of datasets, software and other works that Crossref does not have, under <a href="https://creativecommons.org/publicdomain/zero/1.0/" rel="noopener">CC0 1.0</a>.</li>
<li><a href="https://openalex.org" rel="noopener">OpenAlex</a>: names of journals that Crossref does not have, under <a href="https://creativecommons.org/publicdomain/zero/1.0/" rel="noopener">CC0 1.0</a>.</li>
<li><a href="https://www.gleif.org" rel="noopener">GLEIF</a>: legal names and identifiers of companies, under <a href="https://creativecommons.org/publicdomain/zero/1.0/" rel="noopener">CC0 1.0</a> (<a href="https://www.gleif.org/en/meta/lei-data-terms-of-use" rel="noopener">its terms</a>).</li>
</ul>
<h3>Planned</h3>
<ul>
<li><a href="https://openalex.org" rel="noopener">OpenAlex</a>: publications and research topics, under <a href="https://creativecommons.org/publicdomain/zero/1.0/" rel="noopener">CC0 1.0</a>.</li>
</ul>
<h2>Icons</h2>
<p><a href="https://tabler.io/icons" rel="noopener">Tabler Icons</a> by Paweł Kuna, used under the MIT licence.</p>
<details><summary class="cursor-pointer">Read the licence</summary><pre class="mt-3 whitespace-pre-wrap text-xs">{{ file_get_contents(resource_path('licenses/tabler-icons.txt')) }}</pre></details>
<h2>Photographs</h2>
<p>Every image is stored on our own servers.</p>
<p><a href="https://www.pexels.com/photo/close-up-shot-of-a-book-6801054/" rel="noopener">Open book</a> on the About page, by Ahmet Polat, used under the <a href="https://www.pexels.com/license/" rel="noopener">Pexels licence</a>.</p>
<h2>Illustrations</h2>
<p>The other drawings, including the sample certificate, were made for {{ brand('name') }}. The names and IDs in them are not real.</p>
@endsection
