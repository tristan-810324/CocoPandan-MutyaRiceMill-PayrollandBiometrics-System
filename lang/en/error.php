<?php
declare(strict_types=1);

// Error pages (includes/helpers.php: 403, 404, 419 expired form, 500).
return [
    'error.403.title' => 'Access denied',
    'error.403.text' => 'You do not have permission to open this page.',
    'error.404.title' => 'Page not found',
    'error.404.text' => 'The page you are looking for does not exist or was moved.',
    'error.419.title' => 'Page expired',
    'error.419.text' => 'Your form expired for security reasons. Go back, refresh the page, and try again.',
    'error.500.title' => 'Something went wrong',
    'error.500.text' => 'An unexpected error happened. Please try again. If it keeps happening, give this code to the Admin.',
];
