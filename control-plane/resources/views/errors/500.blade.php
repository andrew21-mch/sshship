@include('errors.layout', [
    'code'    => '500',
    'title'   => 'Server error',
    'message' => 'Something went wrong on our end. Try again in a moment, or check the logs.',
])
