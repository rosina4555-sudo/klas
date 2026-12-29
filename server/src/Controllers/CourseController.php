<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Http\ApiException;
use App\Http\Router;
use App\Services\LearningService;

final class CourseController
{
    public function __construct(private readonly LearningService $learning)
    {
    }

    public function register(Router $router): void
    {
        $router->get('/api/courses', fn () => $this->index());
        $router->get('/api/courses/{slug}', fn (array $p) => $this->show(rawurldecode($p['slug']), auth_user_id()));
        $router->get('/api/categories', fn () => json_response(200, ['categories' => $this->learning->categories()]));
    }

    private function index(): void
    {
        $query = isset($_GET['q']) ? (string) $_GET['q'] : null;
        $category = isset($_GET['category']) ? (string) $_GET['category'] : null;
        json_response(200, [
            'courses' => $this->learning->catalogue($query, $category),
            'categories' => $this->learning->categories(),
        ]);
    }

    private function show(string $slug, ?int $userId): void
    {
        json_response(200, ['course' => $this->learning->courseDetail($slug, $userId)]);
    }
}
