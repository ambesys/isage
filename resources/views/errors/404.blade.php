@include('errors.page', [
    'code' => 404,
    'scene' => 'missing',
    'title' => 'Page not found',
    'message' => 'The address may be mistyped, or the page may have moved or been removed.',
    'links' => ['Verify an ID' => '/verify', 'Contact us' => '/contact'],
])
