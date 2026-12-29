<?php
declare(strict_types=1);

// Front controller for the Klas API. Start with: php -S 127.0.0.1:8000 -t server/public server/public/index.php
// This file also defines the small request helpers used by the controllers.

$projectRoot = dirname(__DIR__, 2);
require $projectRoot . '/server/src/bootstrap.php';
require $projectRoot . '/server/src/request_helpers.php';

use App\Controllers\AuthController;
use App\Controllers\CourseController;
use App\Controllers\LearnController;
use App\Controllers\OrderController;
use App\Http\ApiException;
use App\Http\Router;
use App\Repositories\CourseRepository;
use App\Repositories\EnrollmentRepository;
use App\Repositories\ProgressRepository;
use App\Services\AuthService;
use App\Services\LearningService;
use App\Services\MediaService;
use App\Services\OrderService;
use App\Services\PaystackService;

date_default_timezone_set('UTC');

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (!str_starts_with($path, '/api/')) {
    json_response(404, ['error' => ['code' => 'not_found', 'message' => 'This address does not exist.']]);
}
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$router = new Router();

try {
    $auth = AuthService::make();
    request_context($auth);

    (new AuthController($auth))->register($router);
    (new CourseController(LearningService::make()))->register($router);
    (new OrderController(OrderService::make(), new PaystackService()))->register($router);
    (new LearnController(
        LearningService::make(),
        new MediaService(),
        CourseRepository::make(),
        EnrollmentRepository::make(),
        ProgressRepository::make()
    ))->register($router);

    $router->dispatch($method, $path);
} catch (ApiException $e) {
    json_response($e->status, ['error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]]);
} catch (Throwable $e) {
    error_log('[api] ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine());
    json_response(500, ['error' => ['code' => 'server_error', 'message' => 'Something went wrong on our side. Try again.']]);
}
