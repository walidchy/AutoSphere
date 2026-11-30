<?php

use App\Models\User;
use App\Services\Bookings;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (!$app->environment('testing') || config('database.default') !== 'pgsql'
    || config('database.connections.pgsql.database') !== 'autosphere_test') {
    throw new RuntimeException('This fixture requires the isolated PostgreSQL test database.');
}
$customer = User::findOrFail((int) $argv[1]);
$input = json_decode(base64_decode($argv[2], true), true, flags: JSON_THROW_ON_ERROR);
echo 'ready'.PHP_EOL;
flush();
try {
    $app->make(Bookings::class)->create($customer, $customer, $input);
    echo '201'.PHP_EOL;
} catch (HttpExceptionInterface $exception) {
    echo $exception->getStatusCode().PHP_EOL;
}
