<?php
declare(strict_types=1);

// Sample catalogue data for local development.
// Replace these with your real courses before launch: title, instructor, price
// (integer pesewas, so GH₵ 120 is 12000), outcomes, requirements and lessons.
// Safe to re-run: courses that already exist (by slug) are left untouched.
//
// Videos: local WebM/MP4 files live in server/storage/media and their file name is
// used in video_url (for example "/media/bookkeeping-lesson-01.webm"). The API streams
// them through short-lived signed URLs with an enrollment check.

use App\Database;

if (!function_exists('config')) {
    require __DIR__ . '/src/bootstrap.php';
}

$videoPrefixes = [
    'bookkeeping-for-small-shops' => 'bookkeeping',
    'pricing-for-small-businesses' => 'pricing',
    'product-photos-with-your-phone' => 'photos',
];
$video = static fn (string $slug, int $position): string => sprintf(
    '/media/%s-lesson-%02d.webm',
    $videoPrefixes[$slug] ?? 'lesson',
    $position
);

$courses = [
    [
        'slug' => 'bookkeeping-for-small-shops',
        'title' => 'Bookkeeping for small shops',
        'subtitle' => 'Keep clear records of every sale and cost, so you always know what your business earned.',
        'description' => 'A short, practical course for shop owners and traders. You will set up one cash book, keep receipts in order, check your records against mobile money and the bank, and close each month with a clear profit figure.',
        'category' => 'Business',
        'cover_path' => '/covers/bookkeeping.jpg',
        'price_pesewas' => 12000,
        'instructor_name' => 'Akosua Boateng',
        'instructor_bio' => 'Akosua has kept the books for small shops and market traders for more than ten years. She teaches the simple system she uses every day: one cash book, one receipt folder and a short weekly check.',
        'outcomes' => [
            'Record sales and costs the day they happen',
            'Keep receipts and invoices in one place',
            'Match your cash book with mobile money and bank statements',
            'Know your profit each month without guessing',
            'Prepare clean records for your tax filing',
        ],
        'requirements' => [
            'A notebook, a pen and a way to keep receipts',
            'No accounting experience needed',
            'A phone or computer to watch the lessons',
        ],
        'modules' => [
            [
                'title' => 'Start with one cash book',
                'lessons' => [
                    ['Why a cash book is enough', 'What a cash book does, and why one book beats five apps when you are starting out.', 312, true],
                    ['Set up your cash book', 'Draw the columns you need and label the first page of your book.', 268, false],
                    ['Record a sale the same day', 'Write down a sale at the counter, before the day gets busy.', 295, false],
                ],
            ],
            [
                'title' => 'Receipts and costs',
                'lessons' => [
                    ['Keep receipts so you can find them', 'A simple folder and number system that takes a second per receipt.', 241, false],
                    ['Record a cost and a supplier payment', 'Enter a cost once, and keep your supplier bills easy to check.', 287, false],
                    ['Separate business money from personal money', 'Set up a clean split so your books show the true profit.', 233, false],
                ],
            ],
            [
                'title' => 'Check your money',
                'lessons' => [
                    ['Match your cash book with mobile money', 'Compare your records with your mobile money statement line by line.', 326, false],
                    ['Match your cash book with your bank statement', 'Tick off what matches and list what does not.', 304, false],
                    ['Find and fix a mistake', 'A short method for tracing a wrong figure without starting again.', 274, false],
                ],
            ],
            [
                'title' => 'Close the month',
                'lessons' => [
                    ['Work out your profit', 'Add up sales, take away costs and read the result.', 298, false],
                    ['Read your monthly summary', 'Three numbers to check every month before you spend.', 256, false],
                    ['Prepare records for tax filing', 'Put your records in order so filing day is calm.', 318, false],
                ],
            ],
        ],
    ],
    [
        'slug' => 'pricing-for-small-businesses',
        'title' => 'Pricing your products and services',
        'subtitle' => 'Set prices that cover your costs and leave a fair margin, without guessing.',
        'description' => 'A practical guide to pricing for makers, traders and service providers. You will work out your true cost per item, include transport and wastage, choose a margin you can explain, and review prices when supplier costs change.',
        'category' => 'Finance',
        'cover_path' => '/covers/pricing.svg',
        'price_pesewas' => 9500,
        'instructor_name' => 'Kwame Asante',
        'instructor_bio' => 'Kwame works with small makers and service businesses to set clear price lists. He focuses on simple sums you can do on paper or with a phone calculator.',
        'outcomes' => [
            'Work out the true cost of making or buying one item',
            'Include transport, packaging and wastage in your price',
            'Calculate a margin in pesewas and percentages',
            'Price bundles without losing money on the extras',
            'Review and explain a price change when costs rise',
        ],
        'requirements' => [
            'A calculator or phone',
            'Your last supplier receipt or price list',
            'No finance background needed',
        ],
        'modules' => [
            [
                'title' => 'Know your costs',
                'lessons' => [
                    ['What one item really costs you', 'Start with the purchase or making cost and add the costs people forget.', 285, true],
                    ['Adding transport and packaging', 'Share delivery and wrapper costs fairly across what you sell.', 270, false],
                    ['Allowing for wastage and damaged stock', 'What to do when some items break, spill or go unsold.', 240, false],
                ],
            ],
            [
                'title' => 'Setting the price',
                'lessons' => [
                    ['Cost plus a margin', 'Add your margin in cedis first, then see what percentage it is.', 305, false],
                    ['Pricing bundles and sets', 'Put items together without giving away your profit.', 290, false],
                    ['When to change a price', 'Spot when a supplier increase means your price must move.', 265, false],
                ],
            ],
        ],
    ],
    [
        'slug' => 'product-photos-with-your-phone',
        'title' => 'Product photos with your phone',
        'subtitle' => 'Take clear, honest photos of what you sell using daylight and the phone you already have.',
        'description' => 'A short course for online sellers who photograph their own products. You will set up near a window, arrange simple backgrounds, tidy brightness and crop without heavy filters, and write captions that answer buyer questions.',
        'category' => 'Marketing',
        'cover_path' => '/covers/product-photos.svg',
        'price_pesewas' => 15000,
        'instructor_name' => 'Ama Serwaa',
        'instructor_bio' => 'Ama photographs everyday goods for small online shops. She teaches setups that use a window, a plain cloth and a steady hand.',
        'outcomes' => [
            'Use window light instead of harsh direct sun',
            'Set up a clean background from things at home',
            'Show size, texture and detail in three angles',
            'Crop and brighten photos without changing the product colour',
            'Write captions that answer common buyer questions',
        ],
        'requirements' => [
            'A smartphone with a working camera',
            'A plain cloth or board for a background',
            'A window or shaded doorway with daylight',
        ],
        'modules' => [
            [
                'title' => 'Light and background',
                'lessons' => [
                    ['Use window light, not harsh sun', 'Where to stand and turn your product for soft, even light.', 260, true],
                    ['Simple backgrounds that do not distract', 'Choose one colour and clear away everything else.', 235, false],
                ],
            ],
            [
                'title' => 'Shoot and prepare your photos',
                'lessons' => [
                    ['Three angles buyers want to see', 'Front, side and detail shots that show what you are selling.', 280, false],
                    ['Clean up brightness and crop', 'Straighten and brighten while keeping colours honest.', 250, false],
                    ['Write a caption that answers questions', 'Cover size, material, price and delivery in plain words.', 245, false],
                ],
            ],
        ],
    ],
];

$pdo = Database::pdo();

$courseIds = [];
foreach ($courses as $course) {
    $find = $pdo->prepare('SELECT id FROM courses WHERE slug = ?');
    $find->execute([$course['slug']]);
    $existingId = $find->fetchColumn();
    if ($existingId !== false) {
        $courseIds[$course['slug']] = (int) $existingId;
        echo "Course already exists, skipping: {$course['title']}\n";
        continue;
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO courses (slug, title, subtitle, description, category, cover_path, price_pesewas, currency,
                instructor_name, instructor_bio, outcomes_json, requirements_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $course['slug'],
            $course['title'],
            $course['subtitle'],
            $course['description'],
            $course['category'],
            $course['cover_path'],
            $course['price_pesewas'],
            'GHS',
            $course['instructor_name'],
            $course['instructor_bio'],
            json_encode($course['outcomes'], JSON_UNESCAPED_UNICODE),
            json_encode($course['requirements'], JSON_UNESCAPED_UNICODE),
        ]);
        $courseId = (int) $pdo->lastInsertId();

        $moduleStmt = $pdo->prepare('INSERT INTO modules (course_id, title, position) VALUES (?, ?, ?)');
        $lessonStmt = $pdo->prepare(
            'INSERT INTO lessons (course_id, module_id, title, summary, duration_seconds, video_url, is_preview, position)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $lessonIndex = 0;
        foreach ($course['modules'] as $mIndex => $module) {
            $moduleStmt->execute([$courseId, $module['title'], $mIndex + 1]);
            $moduleId = (int) $pdo->lastInsertId();
            foreach ($module['lessons'] as $lIndex => [$title, $summary, $duration, $isPreview]) {
                $lessonStmt->execute([
                    $courseId,
                    $moduleId,
                    $title,
                    $summary,
                    $duration,
                    $video($course['slug'], $lessonIndex + 1),
                    $isPreview ? 1 : 0,
                    $lessonIndex + 1,
                ]);
                $lessonIndex++;
            }
        }

        $pdo->commit();
        $courseIds[$course['slug']] = $courseId;
        echo "Seeded course: {$course['title']} ({$lessonIndex} lessons).\n";
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// Sample captions and downloadable templates. Stored outside public/ and served only
// through signed URLs after an enrollment check.
$mediaDir = (string) config('media_dir');
if (!is_dir($mediaDir)) {
    mkdir($mediaDir, 0775, true);
}

$captions = [
    'bookkeeping-captions-01.vtt' => [
        'Welcome to Bookkeeping for small shops.',
        'In this lesson: why one cash book is enough when you are starting out.',
        'Write every sale and every cost in the same book on the same day.',
    ],
    'bookkeeping-captions-02.vtt' => [
        'In this lesson you set up your cash book.',
        'Draw seven columns: date, details, reference, money in, money out and balance.',
        'Leave one line between days so the page stays easy to read.',
    ],
    'bookkeeping-captions-04.vtt' => [
        'Receipts prove what you spent and why.',
        'Number each receipt and write the same number beside the entry in your book.',
        'Keep this week and this month in separate envelopes.',
    ],
    'pricing-captions-01.vtt' => [
        'In this lesson we work out what one item really costs you.',
        'Start with the supplier price, then add everything it takes to get the item ready to sell.',
        'Once you know that number, you can set a price with confidence.',
    ],
    'photos-captions-01.vtt' => [
        'Good phone photos start with soft daylight.',
        'Stand facing a window and put your product on a table beside the light.',
        'Turn off the room lamp so warm indoor light does not mix with daylight.',
    ],
];

foreach ($captions as $fileName => $lines) {
    $vtt = "WEBVTT\n\n";
    foreach ($lines as $i => $line) {
        $start = sprintf('%02d:%02d.000', 0, $i * 5);
        $end = sprintf('%02d:%02d.000', 0, ($i + 1) * 5);
        $vtt .= ($i + 1) . "\n$start --> $end\n$line\n\n";
    }
    $target = $mediaDir . '/' . $fileName;
    if (!is_file($target)) {
        file_put_contents($target, $vtt);
    }
}

$templates = [
    'cash-book-template.csv' => implode("\n", [
        'Date,Details,Reference,Category,Money in (GHS),Money out (GHS),Balance (GHS)',
        '2026-01-05,Opening balance,,Capital,500.00,0.00,500.00',
        '2026-01-05,Sale of notebooks,S01,Sales,60.00,0.00,560.00',
        '2026-01-06,Delivery to market,D01,Transport,0.00,25.00,535.00',
        '',
    ]),
    'receipt-log-template.csv' => implode("\n", [
        'Receipt number,Date,Supplier or customer,What it was for,Amount (GHS),Cash or mobile money',
        'R001,2026-01-06,Supplier invoice 114,Packaging bags,45.00,Cash',
        'R002,2026-01-07,Customer sale S02,Sale of soap,80.00,Mobile money',
        '',
    ]),
    'mobile-money-check-template.csv' => implode("\n", [
        'Date,Transaction reference,Statement amount (GHS),Cash book amount (GHS),Difference (GHS),Checked (Y/N),Note',
        '2026-01-07,MM-001,80.00,80.00,0.00,Y,Matched',
        '2026-01-07,MM-002,35.00,53.00,18.00,N,Check reversed digits',
        '',
    ]),
    'item-costing-sheet.csv' => implode("\n", [
        'Cost item,Amount for batch (GHS),Units in batch,Cost per unit (GHS)',
        'Materials,400.00,20,20.00',
        'Packaging,40.00,20,2.00',
        'Transport,60.00,20,3.00',
        'Total cost,500.00,20,25.00',
        '',
    ]),
    'photo-shoot-checklist.txt' => implode("\n", [
        'Product photo checklist',
        '',
        '1. Wipe the phone lens.',
        '2. Put a plain cloth or board in place near a window.',
        '3. Turn off indoor lamps and flash.',
        '4. Take three angles: front, side, close-up of detail.',
        '5. Check that the colour on screen matches the real item.',
        '6. Write size, material, price and delivery in the caption.',
        '',
    ]),
];

foreach ($templates as $fileName => $content) {
    $target = $mediaDir . '/' . $fileName;
    if (!is_file($target)) {
        file_put_contents($target, $content);
    }
}

$findLesson = $pdo->prepare('SELECT id FROM lessons WHERE course_id = ? AND position = ? LIMIT 1');
$insertFile = $pdo->prepare(
    'INSERT IGNORE INTO lesson_files (course_id, lesson_id, kind, title, file_name, srclang, position)
     VALUES (?, ?, ?, ?, ?, ?, ?)'
);

$link = static function (string $courseSlug, int $position, string $kind, string $title, string $fileName, string $srclang = 'en', int $filePos = 1) use ($courseIds, $findLesson, $insertFile, $pdo): void {
    if (!isset($courseIds[$courseSlug])) {
        return;
    }
    $courseId = $courseIds[$courseSlug];
    $findLesson->execute([$courseId, $position]);
    $lessonId = $findLesson->fetchColumn();
    if ($lessonId === false) {
        return;
    }
    $insertFile->execute([$courseId, (int) $lessonId, $kind, $title, $fileName, $srclang, $filePos]);
};

// Captions on previews and early lessons; downloads on paid lessons for buyers.
$link('bookkeeping-for-small-shops', 1, 'captions', 'English', 'bookkeeping-captions-01.vtt', 'en', 1);
$link('bookkeeping-for-small-shops', 2, 'captions', 'English', 'bookkeeping-captions-02.vtt', 'en', 1);
$link('bookkeeping-for-small-shops', 2, 'download', 'Cash book template (CSV)', 'cash-book-template.csv', 'en', 2);
$link('bookkeeping-for-small-shops', 4, 'captions', 'English', 'bookkeeping-captions-04.vtt', 'en', 1);
$link('bookkeeping-for-small-shops', 4, 'download', 'Receipt log template (CSV)', 'receipt-log-template.csv', 'en', 2);
$link('bookkeeping-for-small-shops', 8, 'download', 'Mobile money matching sheet (CSV)', 'mobile-money-check-template.csv', 'en', 1);

$link('pricing-for-small-businesses', 1, 'captions', 'English', 'pricing-captions-01.vtt', 'en', 1);
$link('pricing-for-small-businesses', 2, 'captions', 'English', 'pricing-captions-01.vtt', 'en', 1);
$link('pricing-for-small-businesses', 2, 'download', 'Item costing sheet (CSV)', 'item-costing-sheet.csv', 'en', 1);

$link('product-photos-with-your-phone', 1, 'captions', 'English', 'photos-captions-01.vtt', 'en', 1);
$link('product-photos-with-your-phone', 2, 'download', 'Photo shoot checklist (text)', 'photo-shoot-checklist.txt', 'en', 1);

echo "Lesson captions and downloadable templates are ready.\n";
