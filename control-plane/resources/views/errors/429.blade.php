@include('errors.layout', [
    'code'    => '429',
    'title'   => 'Too many requests',
    'message' => 'You\'re making requests too quickly. Please wait a moment and try again.',
])
