<?php
// api/generate-meta.php

declare(strict_types=1);

header('Content-Type: application/json');

// When installed via Composer in a consuming project, use its autoloader instead:
// require_once __DIR__ . '/../../../autoload.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Yohns\MetaGen\MetaGeneratorFactory;
use Yohns\MetaGen\RateLimitException;
use Yohns\MetaGen\RateLimiter;

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	echo json_encode(['error' => 'Method not allowed']);
	exit;
}

try {
	$input = json_decode(file_get_contents('php://input'), true);
	$blurb = trim($input['blurb'] ?? '');

	if ($blurb === '') {
		http_response_code(400);
		echo json_encode(['error' => 'A content blurb is required']);
		exit;
	}

	if (mb_strlen($blurb) > 2000) {
		http_response_code(400);
		echo json_encode(['error' => 'Blurb must be 2000 characters or fewer']);
		exit;
	}

	$config = require __DIR__ . '/../config/ai.php';

	// Rate limiting
	$rl = $config['rate_limit'] ?? [];
	if (!empty($rl['enabled'])) {
		$limiter = new RateLimiter(
			storagePath: $rl['storage_path'],
			rpm: $rl['rpm'] ?? 5,
			rpd: $rl['rpd'] ?? 20,
		);
		$limiter->check($_SERVER['REMOTE_ADDR']);
	}

	$generator = MetaGeneratorFactory::make($config);
	$result = $generator->generate($blurb);

	echo json_encode([
		'success'  => true,
		'provider' => $config['provider'],
		'data'     => $result,
	]);

} catch (RateLimitException $e) {
	http_response_code(429);
	echo json_encode(['error' => $e->getMessage()]);
} catch (\InvalidArgumentException $e) {
	http_response_code(500);
	echo json_encode(['error' => 'Configuration error: ' . $e->getMessage()]);
} catch (\RuntimeException $e) {
	http_response_code(502);
	echo json_encode(['error' => $e->getMessage()]);
} catch (\Throwable $e) {
	http_response_code(500);
	echo json_encode(['error' => 'An unexpected error occurred']);
}
