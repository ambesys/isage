@include('errors.page', [
    'code' => 403,
    'scene' => 'locked',
    'title' => 'You cannot open this page',
    'message' => $exception->getMessage() ?: 'Your account does not have access to it. If you think it should, please contact us.',
    'links' => ['Contact us' => '/contact'],
])
