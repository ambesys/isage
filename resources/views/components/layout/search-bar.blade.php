{{-- Opens under the top bar. The browser opens, focuses and closes it (Escape, or a click elsewhere), so no JavaScript is needed. Same bar as in TopBar.vue. --}}
<div id="site-search" popover class="search-bar">
    <form action="{{ url('/search') }}" method="get" role="search" aria-label="Whole site" class="container-page flex gap-2 py-4">
        <label for="top-q" class="sr-only">Search people, organizations and publications</label>
        <input id="top-q" name="q" type="search" maxlength="200" autofocus placeholder="Search people, organizations, publications" class="w-full min-w-0 rounded-md border border-line bg-paper px-4 py-2.5 text-base">
        <button type="submit" class="btn-primary shrink-0">Search</button>
    </form>
</div>
