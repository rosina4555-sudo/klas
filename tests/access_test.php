<?php
declare(strict_types=1);

/**
 * End-to-end access rules test for Klas.
 *
 * Run: php tests/access_test.php   (or npm test)
 *
 * Starts its own PHP API server on a local port (or uses TEST_API_URL if set),
 * creates temporary courses and users, checks access rules over real HTTP, and
 * removes every row and file it created afterwards.
 */

require dirname(__DIR__) . '/server/src/bootstrap.php';

use App\Database;
use App\Services\OrderService;

$root = dirname(__DIR__);
$mediaDir = (string) config('media_dir');
$pdo = Database::pdo();
$paystack = new App\Services\PaystackService();

$baseUrl = rtrim((string) getenv('TEST_API_URL'), '/');
$serverProc = null;
$serverPipes = [];

if ($baseUrl === '') {
    $port = 18100 + random_int(0, 800);
    $baseUrl = "http://127.0.0.1:$port";
    $serverProc = proc_open(
        [
            PHP_BINARY,
            '-S',
            "127.0.0.1:$port",
            '-t',
            $root . '/server/public',
            $root . '/server/public/index.php',
        ],
        [0 => ['file', '/dev/null', 'r'], 1 => ['file', sys_get_temp_dir() . '/klas-access-test-server.log', 'a'], 2 => ['file', sys_get_temp_dir() . '/klas-access-test-server.log', 'a']],
        $serverPipes
    );
}

$passed = 0;
$failures = [];
$createdUserIds = [];
$createdCourseIds = [];
$testFileNames = ['klas-test-clip.mp4', 'klas-test-cap.vtt', 'klas-test-paid.csv', 'klas-test-notes.csv'];

function check(bool $condition, string $label): void
{
    global $passed, $failures;
    if ($condition) {
        $passed++;
        echo "  ok  $label\n";
    } else {
        $failures[] = $label;
        echo "FAIL  $label\n";
    }
}

function section(string $title): void
{
    echo "\n== $title ==\n";
}

/**
 * @return array{status:int, headers:array<string,string>, body:string, json:array<string,mixed>}
 */
function http(string $method, string $url, ?string $rawBody = null, ?string $token = null, array $headers = []): array
{
    global $baseUrl;
    if (str_starts_with($url, '/')) {
        $url = $baseUrl . $url;
    }
    $ch = curl_init($url);
    $responseHeaders = [];
    $headerLines = [];
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders, &$headerLines): int {
            $headerLines[] = trim($line);
            $len = strlen($line);
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $responseHeaders[strtolower(trim($k))] = trim($v);
            }
            return $len;
        },
    ]);
    $allHeaders = ['Accept: application/json'];
    if ($token !== null && $token !== '') {
        $allHeaders[] = 'Authorization: Bearer ' . $token;
    }
    foreach ($headers as $key => $value) {
        $allHeaders[] = "$key: $value";
    }
    if ($rawBody !== null) {
        $allHeaders[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, $rawBody);
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $allHeaders);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $bodyStr = is_string($body) ? $body : '';
    $decoded = json_decode($bodyStr, true);

    return [
        'status' => $status,
        'headers' => $responseHeaders,
        'body' => $bodyStr,
        'json' => is_array($decoded) ? $decoded : [],
    ];
}

function api(string $method, string $path, ?array $body = null, ?string $token = null): array
{
    return http($method, $path, $body !== null ? json_encode($body) : null, $token);
}

function queryOne(PDO $pdo, string $sql, array $params = []): ?array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row !== false ? $row : null;
}

function queryCount(PDO $pdo, string $sql, array $params = []): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function cleanup(PDO $pdo, string $mediaDir, array $userIds, array $courseIds, array $fileNames, string $root): void
{
    foreach ($fileNames as $name) {
        $path = $mediaDir . '/' . basename($name);
        if (is_file($path)) {
            @unlink($path);
        }
    }
    if ($userIds) {
        $in = implode(',', array_map('intval', $userIds));
        $pdo->exec("DELETE FROM progress WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM enrollments WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM orders WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM auth_tokens WHERE user_id IN ($in)");
        $pdo->exec("DELETE FROM users WHERE id IN ($in)");
    }
    // Also clear any leftover users from an interrupted earlier test run.
    $stale = $pdo->query("SELECT id FROM users WHERE email LIKE 'klas-test-%@example.com'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($stale as $id) {
        $id = (int) $id;
        $pdo->exec("DELETE FROM progress WHERE user_id = $id");
        $pdo->exec("DELETE FROM enrollments WHERE user_id = $id");
        $pdo->exec("DELETE FROM orders WHERE user_id = $id");
        $pdo->exec("DELETE FROM auth_tokens WHERE user_id = $id");
        $pdo->exec("DELETE FROM users WHERE id = $id");
    }
    $staleCourses = $pdo->query("SELECT id FROM courses WHERE slug LIKE 'access-test-%'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($staleCourses as $id) {
        $stmt = $pdo->prepare('DELETE FROM courses WHERE id = ?');
        $stmt->execute([(int) $id]);
    }
    foreach ($courseIds as $courseId) {
        $stmt = $pdo->prepare('DELETE FROM courses WHERE id = ?');
        $stmt->execute([(int) $courseId]);
    }
}

function runRefundCli(string $root, string $reference): int
{
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/server/refund.php') . ' ' . escapeshellarg($reference);
    exec($cmd . ' 2>&1', $output, $code);
    return $code;
}

function createTestCourse(PDO $pdo, string $slug, string $title, int $pricePesewas, array &$createdCourseIds): array
{
    $pdo->prepare(
        "INSERT INTO courses (slug, title, subtitle, description, category, cover_path, price_pesewas, currency,
            instructor_name, instructor_bio, outcomes_json, requirements_json)
         VALUES (?, ?, 'Test subtitle', 'Test description', 'Testing', '/covers/bookkeeping.jpg', ?, 'GHS',
            'Test Instructor', 'Test bio', '[\"Outcome one\"]', '[\"Requirement one\"]')"
    )->execute([$slug, $title, $pricePesewas]);
    $courseId = (int) $pdo->lastInsertId();
    $createdCourseIds[] = $courseId;

    $pdo->prepare('INSERT INTO modules (course_id, title, position) VALUES (?, ?, 1)')->execute([$courseId, 'Module one']);
    $moduleId = (int) $pdo->lastInsertId();

    $lessonStmt = $pdo->prepare(
        'INSERT INTO lessons (course_id, module_id, title, summary, duration_seconds, video_url, is_preview, position)
         VALUES (?, ?, ?, ?, 300, ?, ?, ?)'
    );
    $lessonIds = [];
    foreach ([[true, 'klas-test-clip.mp4'], [false, 'klas-test-clip.mp4'], [false, 'klas-test-clip.mp4'], [false, 'klas-test-clip.mp4']] as $i => [$preview, $video]) {
        $lessonStmt->execute([$courseId, $moduleId, "Test lesson " . ($i + 1), 'Summary', $video, $preview ? 1 : 0, $i + 1]);
        $lessonIds[] = (int) $pdo->lastInsertId();
    }

    $fileStmt = $pdo->prepare(
        'INSERT INTO lesson_files (course_id, lesson_id, kind, title, file_name, srclang, position)
         VALUES (?, ?, ?, ?, ?, \'en\', ?)'
    );
    $fileStmt->execute([$courseId, $lessonIds[0], 'captions', 'English', 'klas-test-cap.vtt', 1]);
    // Put a download row on the PREVIEW lesson on purpose to prove it never leaks to non-buyers.
    $fileStmt->execute([$courseId, $lessonIds[0], 'download', 'Preview paid-only sheet', 'klas-test-paid.csv', 2]);
    $fileStmt->execute([$courseId, $lessonIds[1], 'captions', 'English', 'klas-test-cap.vtt', 1]);
    $fileStmt->execute([$courseId, $lessonIds[1], 'download', 'Lesson notes CSV', 'klas-test-notes.csv', 2]);

    return ['id' => $courseId, 'slug' => $slug, 'price' => $pricePesewas, 'lessons' => $lessonIds];
}

/** @return array{id:int, token:string} */
function registerTestUser(string $label, array &$createdUserIds): array
{
    $suffix = bin2hex(random_bytes(4));
    $res = api('POST', '/api/auth/register', [
        'name' => 'Test ' . $label,
        'email' => "klas-test-$label-$suffix@example.com",
        'password' => 'Password123!',
    ]);
    if ($res['status'] !== 201) {
        throw new RuntimeException('Could not register test user: ' . $res['body']);
    }
    $id = (int) $res['json']['user']['id'];
    $createdUserIds[] = $id;
    return ['id' => $id, 'token' => (string) $res['json']['token']];
}

function createOrder(array $user, string $slug, string $method = 'card'): array
{
    $res = api('POST', '/api/orders', ['course_slug' => $slug, 'payment_method' => $method, 'amount_pesewas' => 1], $user['token']);
    if ($res['status'] !== 201) {
        throw new RuntimeException('Could not create order: ' . $res['body']);
    }
    return $res['json'];
}

function payOrder(array $user, string $reference): void
{
    global $pdo, $paystack;
    if (!$paystack->enabled()) {
        $res = api('POST', "/api/orders/$reference/test-confirm", [], $user['token']);
        if ($res['status'] !== 200 || ($res['json']['order']['status'] ?? '') !== 'paid') {
            throw new RuntimeException('Test confirm failed: ' . $res['body']);
        }
        return;
    }
    $order = queryOne($pdo, 'SELECT * FROM orders WHERE reference = ?', [$reference]);
    deliverChargeSuccess($order);
}

function deliverChargeSuccess(array $order): void
{
    global $paystack;
    $event = [
        'event' => 'charge.success',
        'data' => [
            'status' => 'success',
            'amount' => (int) $order['amount_pesewas'],
            'currency' => $order['currency'],
            'reference' => $order['reference'],
        ],
    ];
    if ($paystack->enabled()) {
        $raw = json_encode($event);
        $res = http('POST', '/api/webhook/paystack', $raw, null, [
            'x-paystack-signature' => hash_hmac('sha512', $raw, (string) config('paystack_secret')),
        ]);
        if ($res['status'] !== 200) {
            throw new RuntimeException('Signed webhook failed: ' . $res['body']);
        }
        return;
    }
    OrderService::make()->handleWebhookEvent($event);
}

$registered = false;
register_shutdown_function(static function () use (&$registered, $pdo, $mediaDir, &$createdUserIds, &$createdCourseIds, $testFileNames, $root, &$serverProc): void {
    if (!$registered) {
        cleanup($pdo, $mediaDir, $createdUserIds, $createdCourseIds, $testFileNames, $root);
        $registered = true;
    }
    if (is_resource($serverProc)) {
        proc_terminate($serverProc);
        proc_close($serverProc);
    }
});

try {
    // Wait for the test API server to answer.
    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $probe = http('GET', '/api/courses');
        if ($probe['status'] === 200) {
            $ready = true;
            break;
        }
        usleep(100000);
    }
    if (!$ready) {
        throw new RuntimeException("API did not come up at $baseUrl");
    }

    cleanup($pdo, $mediaDir, [], [], $testFileNames, $root);

    file_put_contents($mediaDir . '/klas-test-clip.mp4', str_repeat("\x01\x02\x03\x04", 1024));
    file_put_contents($mediaDir . '/klas-test-cap.vtt', "WEBVTT\n\n1\n00:00.000 --> 00:05.000\nTest caption cue\n");
    file_put_contents($mediaDir . '/klas-test-paid.csv', "item,amount\npaid-only,10.00\n");
    file_put_contents($mediaDir . '/klas-test-notes.csv', "item,amount\nnotebook,20.00\n");

    $slugA = 'access-test-a-' . bin2hex(random_bytes(4));
    $courseA = createTestCourse($pdo, $slugA, 'Access test course A', 12000, $createdCourseIds);
    [$a1, $a2, $a3] = $courseA['lessons'];

    $slugB = 'access-test-b-' . bin2hex(random_bytes(4));
    $courseB = createTestCourse($pdo, $slugB, 'Access test course B', 9500, $createdCourseIds);
    $bLesson = $courseB['lessons'][1];

    $previewFileId = (int) queryOne($pdo, "SELECT id FROM lesson_files WHERE lesson_id = ? AND kind = 'captions'", [$a1])['id'];
    $previewDownloadId = (int) queryOne($pdo, "SELECT id FROM lesson_files WHERE lesson_id = ? AND kind = 'download'", [$a1])['id'];
    $paidDownloadId = (int) queryOne($pdo, "SELECT id FROM lesson_files WHERE lesson_id = ? AND kind = 'download'", [$a2])['id'];

    // ------------------------------------------------------------------
    section('Catalogue and public course detail');
    $catalogue = api('GET', '/api/courses');
    check($catalogue['status'] === 200 && count($catalogue['json']['courses']) >= 3, 'Catalogue returns seeded courses');
    check(count($catalogue['json']['categories']) >= 3, 'Catalogue exposes real categories for filtering');
    $finance = api('GET', '/api/courses?category=Finance');
    check(
        $finance['status'] === 200 && $finance['json']['courses'] !== []
        && array_reduce($finance['json']['courses'], static fn ($c, $item) => $c && $item['category'] === 'Finance', true),
        'Category filter returns matching category'
    );
    $search = api('GET', '/api/courses?q=bookkeeping');
    check(
        $search['status'] === 200
        && array_reduce($search['json']['courses'], static fn ($c, $item) => $c || $item['slug'] === 'bookkeeping-for-small-shops', false),
        'Search finds bookkeeping course'
    );
    $publicBookkeeping = api('GET', '/api/courses/bookkeeping-for-small-shops');
    check(
        $publicBookkeeping['status'] === 200
        && ($publicBookkeeping['json']['course']['description'] ?? '') !== ''
        && ($publicBookkeeping['json']['course']['preview_lesson_id'] ?? null) !== null,
        'Course page detail includes description and preview lesson id'
    );

    // ------------------------------------------------------------------
    section('1. Not logged in');
    $guestLesson1 = api('GET', "/api/lessons/$a1");
    check($guestLesson1['status'] === 200 && $guestLesson1['json']['enrolled'] === false, 'Guest can open preview lesson');
    check(($guestLesson1['json']['files'] ?? ['x']) === [], 'Preview response exposes no downloadable files to guest');
    check(count($guestLesson1['json']['captions']) === 1, 'Preview response includes captions for guest');
    check($guestLesson1['json']['next_lesson'] === null, 'Preview response hides next paid lesson in navigation');

    $guestVideoUrl = $guestLesson1['json']['lesson']['video_url'];
    $guestVideo = http('GET', $guestVideoUrl);
    check($guestVideo['status'] === 200 && strlen($guestVideo['body']) === 4096, 'Guest signed video URL streams local video');
    $guestRange = http('GET', $guestVideoUrl, null, null, ['Range' => 'bytes=0-99']);
    check($guestRange['status'] === 206 && strlen($guestRange['body']) === 100, 'Range request on video returns 206 partial content');
    $guestCaption = http('GET', $guestLesson1['json']['captions'][0]['url']);
    check($guestCaption['status'] === 200 && str_starts_with($guestCaption['body'], 'WEBVTT'), 'Guest signed caption URL returns VTT');
    $guestRefresh = api('POST', "/api/lessons/$a1/media");
    check($guestRefresh['status'] === 200 && ($guestRefresh['json']['files'] ?? ['x']) === [], 'Guest can refresh preview media but gets no downloads');

    check(api('GET', "/api/lessons/$a2")['status'] === 403, 'Guest gets 403 on paid lesson');
    check(api('POST', "/api/lessons/$a2/media")['status'] === 403, 'Guest gets 403 refreshing paid lesson media');
    check(api('PUT', "/api/progress/$a2", ['position_seconds' => 10])['status'] === 401, 'Guest gets 401 saving progress');
    check(api('GET', '/api/me/learning')['status'] === 401, 'Guest gets 401 on My learning');
    check(api('GET', "/api/me/courses/$slugA")['status'] === 401, 'Guest gets 401 on player course overview');
    check(api('POST', '/api/orders', ['course_slug' => $slugA])['status'] === 401, 'Guest gets 401 creating an order');

    $tamperedScopeUrl = preg_replace('#/api/media/lessons/' . $a1 . '#', '/api/media/lessons/' . $a2, $guestVideoUrl);
    check(http('GET', $tamperedScopeUrl)['status'] === 403, 'Preview video signature cannot be reused for paid lesson video');
    $crossEndpointUrl = preg_replace('#/api/media/lessons/' . $a1 . '#', '/api/media/files/' . $paidDownloadId, $guestVideoUrl);
    check(http('GET', $crossEndpointUrl)['status'] === 403, 'Video signature cannot be reused on file endpoint');

    // ------------------------------------------------------------------
    section('2. Logged in without purchase');
    $nonBuyer = registerTestUser('nonbuyer', $createdUserIds);
    check(api('GET', "/api/lessons/$a2", null, $nonBuyer['token'])['status'] === 403, 'Non-buyer gets 403 on paid lesson');
    check(api('POST', "/api/lessons/$a2/media", [], $nonBuyer['token'])['status'] === 403, 'Non-buyer gets 403 refreshing paid media');
    check(api('PUT', "/api/progress/$a2", ['position_seconds' => 10], $nonBuyer['token'])['status'] === 403, 'Non-buyer gets 403 saving paid progress');
    check(api('GET', "/api/me/courses/$slugA", null, $nonBuyer['token'])['status'] === 403, 'Non-buyer gets 403 on player overview');

    $nonBuyerPreview = api('GET', "/api/lessons/$a1", null, $nonBuyer['token']);
    check($nonBuyerPreview['status'] === 200 && $nonBuyerPreview['json']['files'] === [], 'Logged-in non-buyer preview still has no downloads');
    $nonBuyerForgedDownload = preg_replace(
        '#/api/media/lessons/' . $a1 . '#',
        '/api/media/files/' . $previewDownloadId,
        $nonBuyerPreview['json']['lesson']['video_url']
    );
    check(http('GET', $nonBuyerForgedDownload)['status'] === 403, 'Non-buyer cannot turn preview video URL into download URL');

    $badMethod = api('POST', '/api/orders', ['course_slug' => $slugA, 'payment_method' => 'crypto'], $nonBuyer['token']);
    check($badMethod['status'] === 422, 'Invalid payment method is rejected with 422');

    $nbOrder = createOrder($nonBuyer, $slugA, 'mobile_money');
    $nbRow = queryOne($pdo, 'SELECT * FROM orders WHERE reference = ?', [$nbOrder['reference']]);
    check((int) $nbRow['amount_pesewas'] === 12000, 'Order stores DB price (12000), ignoring client amount of 1');
    check($nbOrder['status'] === 'pending' && $nbOrder['payment_method'] === 'mobile_money', 'Order is pending with chosen mobile_money method');
    check(api('GET', "/api/lessons/$a2", null, $nonBuyer['token'])['status'] === 403, 'Pending order grants no access to paid lessons');

    // ------------------------------------------------------------------
    section('3. Webhook signature, amount/currency checks and idempotency');
    $webhookUser = registerTestUser('webhook', $createdUserIds);
    $wOrder1 = createOrder($webhookUser, $slugA);
    $forgedBody = json_encode([
        'event' => 'charge.success',
        'data' => ['status' => 'success', 'amount' => 12000, 'currency' => 'GHS', 'reference' => $wOrder1['reference']],
    ]);
    $forged = http('POST', '/api/webhook/paystack', $forgedBody, null, ['x-paystack-signature' => 'forged-signature']);
    $wRow1 = queryOne($pdo, 'SELECT status FROM orders WHERE reference = ?', [$wOrder1['reference']]);
    check($forged['status'] === 401 && $wRow1['status'] === 'pending', 'Forged webhook signature returns 401 and leaves order pending');
    check(api('GET', "/api/lessons/$a2", null, $webhookUser['token'])['status'] === 403, 'Forged webhook grants no access');

    $wOrderBadAmount = createOrder($webhookUser, $slugA);
    OrderService::make()->handleWebhookEvent([
        'event' => 'charge.success',
        'data' => ['status' => 'success', 'amount' => 100, 'currency' => 'GHS', 'reference' => $wOrderBadAmount['reference']],
    ]);
    $badAmountRow = queryOne($pdo, 'SELECT status FROM orders WHERE reference = ?', [$wOrderBadAmount['reference']]);
    check($badAmountRow['status'] === 'failed' && api('GET', "/api/lessons/$a2", null, $webhookUser['token'])['status'] === 403, 'Wrong amount fails order and grants no access');

    // Fresh user for currency mismatch so we can isolate status after failed order.
    $currencyUser = registerTestUser('currency', $createdUserIds);
    $cOrder = createOrder($currencyUser, $slugA);
    OrderService::make()->handleWebhookEvent([
        'event' => 'charge.success',
        'data' => ['status' => 'success', 'amount' => 12000, 'currency' => 'USD', 'reference' => $cOrder['reference']],
    ]);
    $cRow = queryOne($pdo, 'SELECT status FROM orders WHERE reference = ?', [$cOrder['reference']]);
    check($cRow['status'] === 'failed' && api('GET', "/api/lessons/$a2", null, $currencyUser['token'])['status'] === 403, 'Wrong currency fails order and grants no access');

    $statusUser = registerTestUser('status', $createdUserIds);
    $sOrder = createOrder($statusUser, $slugA);
    OrderService::make()->handleWebhookEvent([
        'event' => 'charge.success',
        'data' => ['status' => 'abandoned', 'amount' => 12000, 'currency' => 'GHS', 'reference' => $sOrder['reference']],
    ]);
    $sRow = queryOne($pdo, 'SELECT status FROM orders WHERE reference = ?', [$sOrder['reference']]);
    check($sRow['status'] !== 'paid' && api('GET', "/api/lessons/$a2", null, $statusUser['token'])['status'] === 403, 'Non-success payment status grants no access');

    $wOrder2 = createOrder($webhookUser, $slugA);
    deliverChargeSuccess(queryOne($pdo, 'SELECT * FROM orders WHERE reference = ?', [$wOrder2['reference']]));
    deliverChargeSuccess(queryOne($pdo, 'SELECT * FROM orders WHERE reference = ?', [$wOrder2['reference']]));
    $enrollmentCount = queryCount(
        $pdo,
        'SELECT COUNT(*) FROM enrollments WHERE user_id = ? AND course_id = ?',
        [$webhookUser['id'], $courseA['id']]
    );
    check($enrollmentCount === 1, 'Repeated valid payment event creates exactly one enrollment');
    check(api('GET', "/api/lessons/$a2", null, $webhookUser['token'])['status'] === 200, 'Verified payment grants paid lesson access');
    $alreadyOwned = api('POST', '/api/orders', ['course_slug' => $slugA], $webhookUser['token']);
    check($alreadyOwned['status'] === 409, 'Already-owned course cannot be bought again');

    // Order ownership: non-buyer cannot read or confirm webhookUser's order.
    check(api('GET', '/api/orders/' . $wOrder2['reference'], null, $nonBuyer['token'])['status'] === 404, 'User cannot read another user\'s order');
    check(api('POST', '/api/orders/' . $wOrder2['reference'] . '/test-confirm', [], $nonBuyer['token'])['status'] === 404, 'User cannot confirm another user\'s order');

    // ------------------------------------------------------------------
    section('4. Purchased buyer: test-confirm, signed URLs, downloads');
    $buyer = registerTestUser('buyer', $createdUserIds);
    $bOrderA = createOrder($buyer, $slugA, 'card');
    payOrder($buyer, $bOrderA['reference']);
    $repeatConfirm = api('POST', '/api/orders/' . $bOrderA['reference'] . '/test-confirm', [], $buyer['token']);
    $bEnrollCount = queryCount($pdo, 'SELECT COUNT(*) FROM enrollments WHERE user_id = ? AND course_id = ?', [$buyer['id'], $courseA['id']]);
    check($bEnrollCount === 1, 'Repeated test-confirm keeps one enrollment');

    $detailB = api('GET', "/api/courses/$slugA", null, $buyer['token']);
    check(($detailB['json']['course']['owned'] ?? false) === true, 'Owned flag is true for buyer');

    $lessonB = api('GET', "/api/lessons/$a2", null, $buyer['token']);
    check($lessonB['status'] === 200 && $lessonB['json']['enrolled'] === true, 'Buyer opens paid lesson');
    check(count($lessonB['json']['files']) === 1 && count($lessonB['json']['captions']) === 1, 'Buyer paid lesson returns files and captions');
    check(is_array($lessonB['json']['prev_lesson']) && is_array($lessonB['json']['next_lesson']), 'Buyer gets previous and next lesson navigation');

    $bVideoUrl = $lessonB['json']['lesson']['video_url'];
    $bFileUrl = $lessonB['json']['files'][0]['url'];
    $bCapUrl = $lessonB['json']['captions'][0]['url'];

    $bVideo = http('GET', $bVideoUrl);
    check($bVideo['status'] === 200 && strlen($bVideo['body']) === 4096, 'Buyer signed video URL streams full video');
    $bRange = http('GET', $bVideoUrl, null, null, ['Range' => 'bytes=100-199']);
    check(
        $bRange['status'] === 206
        && substr($bVideo['body'], 100, 100) === $bRange['body']
        && str_starts_with($bRange['headers']['content-range'] ?? '', 'bytes 100-199/4096'),
        'Buyer video Range request returns exact bytes and Content-Range'
    );
    check(http('GET', $bVideoUrl, null, null, ['Range' => 'bytes=99999-'])['status'] === 416, 'Unsatisfiable video Range returns 416');

    $bDownload = http('GET', $bFileUrl);
    check(
        $bDownload['status'] === 200
        && str_contains($bDownload['headers']['content-disposition'] ?? '', 'attachment')
        && str_contains($bDownload['body'], 'notebook,20.00'),
        'Buyer download URL returns CSV attachment'
    );
    check(http('GET', $bCapUrl)['status'] === 200, 'Buyer caption URL works on paid lesson');

    // Tampered and expired signatures.
    $sep = str_contains($bFileUrl, '?') ? '&' : '?';
    $parts = parse_url($bFileUrl, PHP_URL_QUERY);
    parse_str((string) $parts, $q);
    $q['user'] = 0;
    $wrongUserUrl = '/api/media/files/' . $lessonB['json']['files'][0]['id'] . '?' . http_build_query($q);
    check(http('GET', $wrongUserUrl)['status'] === 403, 'Changing user param breaks signature');

    parse_str((string) $parts, $q);
    $q['expires'] = time() + 3600;
    $wrongExpiryUrl = '/api/media/files/' . $lessonB['json']['files'][0]['id'] . '?' . http_build_query($q);
    check(http('GET', $wrongExpiryUrl)['status'] === 403, 'Changing expiry breaks signature');

    $exp = time() - 60;
    $appKey = (string) config('app_key');
    $expiredSig = hash_hmac('sha256', "file:$paidDownloadId:{$buyer['id']}:$exp", $appKey);
    $expiredUrl = "/api/media/files/$paidDownloadId?user={$buyer['id']}&expires=$exp&sig=$expiredSig";
    $expiredRes = http('GET', $expiredUrl);
    check($expiredRes['status'] === 403 && ($expiredRes['json']['error']['code'] ?? '') === 'url_expired', 'Valid signature on expired URL is rejected as expired');

    // Preview lesson download row: signed for buyer it works, unsigned/other-lesson fails.
    $lessonB1 = api('GET', "/api/lessons/$a1", null, $buyer['token']);
    check(count($lessonB1['json']['files']) === 1, 'Buyer sees files on lessons in an owned course');

    // ------------------------------------------------------------------
    section('5. Progress persistence, resume and My learning ordering');
    $overviewNoProgress = api('GET', '/api/me/learning', null, $buyer['token']);
    check(
        ($overviewNoProgress['json']['courses'][0]['continue_lesson']['id'] ?? null) === $a1
        && ($overviewNoProgress['json']['courses'][0]['continue_position_seconds'] ?? -1) === 0,
        'With no progress, continue lesson is the first lesson at position 0'
    );

    $save = api('PUT', "/api/progress/$a2", ['position_seconds' => 45], $buyer['token']);
    check($save['status'] === 200 && $save['json']['position_seconds'] === 45, 'Buyer can save progress position');
    $player1 = api('GET', "/api/me/courses/$slugA", null, $buyer['token']);
    check(($player1['json']['continue_lesson']['id'] ?? null) === $a2, 'Resume points to last touched incomplete lesson');
    $overview1 = api('GET', '/api/me/learning', null, $buyer['token']);
    check(($overview1['json']['courses'][0]['continue_position_seconds'] ?? null) === 45, 'Overview reports saved playback position');

    usleep(1200000);
    api('PUT', "/api/progress/$a2", ['position_seconds' => 300, 'completed' => true], $buyer['token']);
    $player2 = api('GET', "/api/me/courses/$slugA", null, $buyer['token']);
    $overview2 = api('GET', '/api/me/learning', null, $buyer['token']);
    check(
        ($player2['json']['continue_lesson']['id'] ?? null) === $a3
        && ($overview2['json']['courses'][0]['completed_lessons'] ?? 0) === 1,
        'Completing a lesson advances continue lesson to the next one'
    );

    $bOrderB = createOrder($buyer, $slugB, 'mobile_money');
    payOrder($buyer, $bOrderB['reference']);
    api('PUT', "/api/progress/$a3", ['position_seconds' => 10], $buyer['token']);
    usleep(1200000);
    api('PUT', "/api/progress/$bLesson", ['position_seconds' => 60], $buyer['token']);
    $overview3 = api('GET', '/api/me/learning', null, $buyer['token']);
    check(
        ($overview3['json']['courses'][0]['course']['id'] ?? null) === $courseB['id']
        && ($overview3['json']['courses'][1]['course']['id'] ?? null) === $courseA['id'],
        'Most recently studied course comes first in My learning'
    );

    $clamped = api('PUT', "/api/progress/$bLesson", ['position_seconds' => 99999], $buyer['token']);
    check(($clamped['json']['position_seconds'] ?? 0) === 300, 'Progress position is clamped to lesson duration');

    // ------------------------------------------------------------------
    section('6. Refund revokes access and keeps order history');
    $refundCode = runRefundCli($root, $bOrderA['reference']);
    $refundedRow = queryOne($pdo, 'SELECT status FROM orders WHERE reference = ?', [$bOrderA['reference']]);
    check($refundCode === 0 && $refundedRow !== null && $refundedRow['status'] === 'refunded', 'Refund keeps order row with status refunded');

    check(api('GET', "/api/lessons/$a2", null, $buyer['token'])['status'] === 403, 'Refunded buyer gets 403 on paid lesson');
    check(api('POST', "/api/lessons/$a2/media", [], $buyer['token'])['status'] === 403, 'Refunded buyer gets 403 refreshing media');
    check(api('PUT', "/api/progress/$a2", ['position_seconds' => 50], $buyer['token'])['status'] === 403, 'Refunded buyer gets 403 saving progress');
    check(api('GET', "/api/me/courses/$slugA", null, $buyer['token'])['status'] === 403, 'Refunded buyer gets 403 on player overview');

    check(http('GET', $bVideoUrl)['status'] === 403, 'Previously issued unexpired video URL is revoked by refund');
    check(http('GET', $bFileUrl)['status'] === 403, 'Previously issued unexpired download URL is revoked by refund');
    check(http('GET', $bCapUrl)['status'] === 403, 'Previously issued unexpired caption URL for paid lesson is revoked by refund');

    $history = api('GET', '/api/orders/' . $bOrderA['reference'], null, $buyer['token']);
    check($history['status'] === 200 && ($history['json']['order']['status'] ?? '') === 'refunded', 'Refunded order still appears in order history');
    $detailAfterRefund = api('GET', "/api/courses/$slugA", null, $buyer['token']);
    check(($detailAfterRefund['json']['course']['owned'] ?? true) === false, 'Course owned flag flips to false after refund');
    $overviewAfterRefund = api('GET', '/api/me/learning', null, $buyer['token']);
    $remainingIds = array_map(static fn ($item) => $item['course']['id'], $overviewAfterRefund['json']['courses']);
    check($remainingIds === [$courseB['id']], 'Refunded course leaves My learning while other courses stay');

    // Repurchase restores access in the same enrollment row.
    $rebOrder = createOrder($buyer, $slugA, 'mobile_money');
    payOrder($buyer, $rebOrder['reference']);
    $reEnrollRows = $pdo->prepare('SELECT * FROM enrollments WHERE user_id = ? AND course_id = ?');
    $reEnrollRows->execute([$buyer['id'], $courseA['id']]);
    $rows = $reEnrollRows->fetchAll(PDO::FETCH_ASSOC);
    check(count($rows) === 1 && $rows[0]['revoked_at'] === null, 'Repurchase reuses single enrollment row and clears revoked_at');
    check(api('GET', "/api/lessons/$a2", null, $buyer['token'])['status'] === 200, 'Repurchase restores paid lesson access');

    // refund.processed webhook path revokes access too.
    $rUser = registerTestUser('refundwebhook', $createdUserIds);
    $rOrder = createOrder($rUser, $slugB);
    payOrder($rUser, $rOrder['reference']);
    OrderService::make()->handleWebhookEvent([
        'event' => 'refund.processed',
        'data' => ['reference' => $rOrder['reference']],
    ]);
    $rRow = queryOne($pdo, 'SELECT status FROM orders WHERE reference = ?', [$rOrder['reference']]);
    check($rRow['status'] === 'refunded' && api('GET', "/api/lessons/{$courseB['lessons'][1]}", null, $rUser['token'])['status'] === 403, 'refund.processed webhook refunds order and revokes access');

    // Seeded buyer (user 1) data was never touched by tests.
    $seededUser = queryOne($pdo, "SELECT id FROM users WHERE email = 'buyer@example.com'");
    if ($seededUser !== null) {
        $seededOrder = queryOne($pdo, 'SELECT status, amount_pesewas FROM orders WHERE id = 1');
        check($seededOrder !== null && $seededOrder['status'] === 'paid' && (int) $seededOrder['amount_pesewas'] === 12000, 'Pre-existing paid order data is untouched');
    }
} catch (Throwable $e) {
    check(false, 'Unexpected exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
} finally {
    if (!$registered) {
        cleanup($pdo, $mediaDir, $createdUserIds, $createdCourseIds, $testFileNames, $root);
        $registered = true;
    }
    if (is_resource($serverProc)) {
        proc_terminate($serverProc);
        proc_close($serverProc);
        $serverProc = null;
    }
}

echo "\n----------------------------------------\n";
echo "$passed passed, " . count($failures) . " failed.\n";
if ($failures !== []) {
    foreach ($failures as $failure) {
        echo "  - $failure\n";
    }
    exit(1);
}
exit(0);
