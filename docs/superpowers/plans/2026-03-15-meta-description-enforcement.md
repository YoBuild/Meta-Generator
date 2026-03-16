# Meta Description Length Enforcement Implementation Plan

> **For agentic workers:** REQUIRED: Use superpowers:subagent-driven-development (if subagents available) or superpowers:executing-plans to implement this plan. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Enforce meta description length (120-160 chars) server-side with smart truncation, retry logic for too-short descriptions, and improved prompt rules.

**Architecture:** Validation in `AbstractMetaGenerator::parseResponse()`, truncation via new `truncateDescription()` method, retry logic in each provider's `generate()`. New `MetaDescriptionTooShortException` for control flow between parsing and providers.

**Tech Stack:** PHP 8.2+, ext-mbstring for multibyte string handling

**Spec:** `docs/superpowers/specs/2026-03-15-meta-description-enforcement-design.md`

---

## File Structure

| File | Action | Responsibility |
|------|--------|---------------|
| `src/MetaGenerator/MetaDescriptionTooShortException.php` | Create | Exception carrying parsed data for retry flow |
| `src/MetaGenerator/AbstractMetaGenerator.php` | Modify | Updated prompt, `truncateDescription()`, length checks in `parseResponse()` |
| `src/MetaGenerator/GeminiMetaGenerator.php` | Modify | Retry logic in `generate()` |
| `src/MetaGenerator/ClaudeMetaGenerator.php` | Modify | Retry logic in `generate()` |
| `tests/MetaGenerator/TruncateDescriptionTest.php` | Create | Unit tests for truncation logic |
| `tests/MetaGenerator/ParseResponseLengthTest.php` | Create | Unit tests for length validation in parseResponse |

---

## Chunk 1: Exception Class & Truncation

### Task 1: Create MetaDescriptionTooShortException

**Files:**
- Create: `src/MetaGenerator/MetaDescriptionTooShortException.php`

- [ ] **Step 1: Create the exception class**

```php
<?php
// src/MetaGenerator/MetaDescriptionTooShortException.php

declare(strict_types=1);

namespace Yohns\MetaGen;

class MetaDescriptionTooShortException extends \RuntimeException {
	public function __construct(
		private readonly array $data,
		string $message = 'Meta description too short',
	) {
		parent::__construct($message);
	}

	public function getData(): array {
		return $this->data;
	}
}
```

- [ ] **Step 2: Verify autoloading**

Run: `cd D:/0-Laragon/www/2026_websites/Meta-Generator && php -r "require 'vendor/autoload.php'; new Yohns\MetaGen\MetaDescriptionTooShortException(['test' => 1]); echo 'OK';"`
Expected: `OK`

- [ ] **Step 3: Commit**

```bash
git add src/MetaGenerator/MetaDescriptionTooShortException.php
git commit -m "feat: add MetaDescriptionTooShortException for retry control flow"
```

---

### Task 2: Add truncateDescription() to AbstractMetaGenerator

**Files:**
- Modify: `src/MetaGenerator/AbstractMetaGenerator.php:28` (add method before `parseResponse()`)

- [ ] **Step 1: Write the truncation test file**

Create `tests/MetaGenerator/TruncateDescriptionTest.php`. Since `truncateDescription()` is protected, use a concrete test subclass to expose it.

```php
<?php

declare(strict_types=1);

namespace Yohns\MetaGen\Tests;

use PHPUnit\Framework\TestCase;
use Yohns\MetaGen\AbstractMetaGenerator;

/**
 * Concrete subclass to expose protected truncateDescription() for testing.
 */
class TestableTruncator extends AbstractMetaGenerator implements \Yohns\MetaGen\MetaGeneratorInterface {
	public function generate(string $blurb): array {
		return [];
	}

	public function exposeTruncate(string $desc): string {
		return $this->truncateDescription($desc);
	}
}

class TruncateDescriptionTest extends TestCase {
	private TestableTruncator $truncator;

	protected function setUp(): void {
		$this->truncator = new TestableTruncator();
	}

	public function testPassthroughWhenWithinRange(): void {
		$desc = str_repeat('a', 150); // 150 chars — within 120-160
		$this->assertSame($desc, $this->truncator->exposeTruncate($desc));
	}

	public function testPassthroughAtExactly160(): void {
		$desc = str_repeat('a', 160);
		$this->assertSame($desc, $this->truncator->exposeTruncate($desc));
	}

	public function testSentenceBoundaryTruncation(): void {
		// 130 chars ending with period, then more text pushing past 160
		$sentence = str_repeat('a', 129) . '.';          // 130 chars
		$desc = $sentence . ' ' . str_repeat('b', 40);   // 171 chars
		$result = $this->truncator->exposeTruncate($desc);
		$this->assertSame($sentence, $result);
		$this->assertLessThanOrEqual(160, mb_strlen($result));
	}

	public function testWordBoundaryFallbackWhenNoSentenceBoundaryInRange(): void {
		// No sentence-ending punctuation at all
		$desc = str_repeat('word ', 40); // 200 chars, no . ? !
		$result = $this->truncator->exposeTruncate($desc);
		$this->assertLessThanOrEqual(160, mb_strlen($result));
		$this->assertGreaterThanOrEqual(1, mb_strlen($result));
		// Should not end with a space
		$this->assertStringEndsNotWith(' ', $result);
	}

	public function testHardSubstrFallbackForNoSpaces(): void {
		$desc = str_repeat('x', 200); // 200 chars, no spaces or punctuation
		$result = $this->truncator->exposeTruncate($desc);
		$this->assertSame(160, mb_strlen($result));
	}

	public function testSentenceBoundarySkippedIfBelow120(): void {
		// Sentence ends at 80 chars, rest is one long word
		$sentence = str_repeat('a', 79) . '.'; // 80 chars
		$desc = $sentence . str_repeat('b', 100); // 180 chars total
		$result = $this->truncator->exposeTruncate($desc);
		// Should NOT truncate at the period (80 < 120), should use hard substr
		$this->assertSame(160, mb_strlen($result));
	}

	public function testMultibyteCharacterHandling(): void {
		// Use multibyte chars (é = 2 bytes in UTF-8)
		$desc = str_repeat('é', 170); // 170 mb chars
		$result = $this->truncator->exposeTruncate($desc);
		$this->assertSame(160, mb_strlen($result));
	}
}
```

- [ ] **Step 2: Add PHPUnit and configure test autoloading**

Run: `cd D:/0-Laragon/www/2026_websites/Meta-Generator && composer require --dev phpunit/phpunit`

Add the `autoload-dev` key to `composer.json` (after the existing `autoload` block):

```json
"autoload-dev": {
	"psr-4": {
		"Yohns\\MetaGen\\Tests\\": "tests/MetaGenerator/"
	}
}
```

The full `composer.json` should have `autoload` followed by `autoload-dev` followed by `minimum-stability`.

Then run: `composer dump-autoload`

- [ ] **Step 3: Create phpunit.xml**

Create `phpunit.xml` in the project root:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit bootstrap="vendor/autoload.php" colors="true">
	<testsuites>
		<testsuite name="MetaGenerator">
			<directory>tests/MetaGenerator</directory>
		</testsuite>
	</testsuites>
</phpunit>
```

- [ ] **Step 4: Run tests to verify they fail**

Run: `cd D:/0-Laragon/www/2026_websites/Meta-Generator && vendor/bin/phpunit tests/MetaGenerator/TruncateDescriptionTest.php`
Expected: FAIL — `truncateDescription()` method does not exist

- [ ] **Step 5: Implement truncateDescription()**

Add this method to `src/MetaGenerator/AbstractMetaGenerator.php` between `buildPrompt()` and `parseResponse()`:

```php
	/**
	 * Smart-truncate a meta description to fit within 160 characters.
	 * Prefers sentence boundaries, falls back to word boundaries, then hard cut.
	 */
	protected function truncateDescription(string $desc): string {
		if (mb_strlen($desc) <= 160) {
			return $desc;
		}

		// Try sentence boundary (. ? !) where result is 120-160 chars
		$candidate = mb_substr($desc, 0, 160);
		$lastSentence = 0;
		foreach (['.', '?', '!'] as $punct) {
			$pos = mb_strrpos($candidate, $punct);
			if ($pos !== false && ($pos + 1) >= 120 && ($pos + 1) > $lastSentence) {
				$lastSentence = $pos + 1;
			}
		}
		if ($lastSentence > 0) {
			return mb_substr($desc, 0, $lastSentence);
		}

		// Fall back to word boundary (last space at or before 160)
		$lastSpace = mb_strrpos($candidate, ' ');
		if ($lastSpace !== false && $lastSpace > 0) {
			return rtrim(mb_substr($desc, 0, $lastSpace));
		}

		// Hard cut as final fallback
		return mb_substr($desc, 0, 160);
	}
```

- [ ] **Step 6: Run tests to verify they pass**

Run: `cd D:/0-Laragon/www/2026_websites/Meta-Generator && vendor/bin/phpunit tests/MetaGenerator/TruncateDescriptionTest.php`
Expected: All 7 tests PASS

- [ ] **Step 7: Commit**

```bash
git add src/MetaGenerator/AbstractMetaGenerator.php tests/MetaGenerator/TruncateDescriptionTest.php composer.json composer.lock phpunit.xml
git commit -m "feat: add truncateDescription() with smart sentence/word boundary logic"
```

---

## Chunk 2: Prompt Update & parseResponse Length Checks

### Task 3: Update buildPrompt() rules

**Files:**
- Modify: `src/MetaGenerator/AbstractMetaGenerator.php:13-27` (the `buildPrompt()` method)

- [ ] **Step 1: Replace the Rules block in buildPrompt()**

Replace the existing prompt heredoc content with:

```php
	protected function buildPrompt(string $blurb): string {
		return <<<PROMPT
		You are an SEO expert. Based on the content blurb below, generate:
		1. A meta description (maximum 160 characters, compelling, naturally includes the primary keyword)
		2. A list of 5 to 8 SEO keywords relevant to the content

		Rules:
		- Respond ONLY with valid JSON. No markdown, no code fences, no extra text.
		- Use this exact structure: {"meta_description": "...", "keywords": ["kw1", "kw2", ...]}
		- meta_description must be 120–160 characters. Count carefully; if over 160, rewrite shorter.
		- keywords must be lowercase, single words or short phrases
		- Responses must be brief and concise
		- Do NOT include the brand/site name in the meta description
		- Start with an action verb or compelling hook, not "This page..."
		- Do not use filler phrases like "Discover", "Learn more about", "Welcome to"
		- Do not repeat the same keyword in both the description and the keywords list

		Content blurb:
		{$blurb}
		PROMPT;
	}
```

- [ ] **Step 2: Verify syntax**

Run: `cd D:/0-Laragon/www/2026_websites/Meta-Generator && php -l src/MetaGenerator/AbstractMetaGenerator.php`
Expected: `No syntax errors detected`

- [ ] **Step 3: Commit**

```bash
git add src/MetaGenerator/AbstractMetaGenerator.php
git commit -m "feat: expand prompt rules for better meta description quality"
```

---

### Task 4: Add length validation to parseResponse()

**Files:**
- Modify: `src/MetaGenerator/AbstractMetaGenerator.php:36-58` (the `parseResponse()` method)
- Create: `tests/MetaGenerator/ParseResponseLengthTest.php`

- [ ] **Step 1: Write the parseResponse length test file**

```php
<?php

declare(strict_types=1);

namespace Yohns\MetaGen\Tests;

use PHPUnit\Framework\TestCase;
use Yohns\MetaGen\AbstractMetaGenerator;
use Yohns\MetaGen\MetaDescriptionTooShortException;

/**
 * Concrete subclass to expose protected parseResponse() for testing.
 */
class TestableParser extends AbstractMetaGenerator implements \Yohns\MetaGen\MetaGeneratorInterface {
	public function generate(string $blurb): array {
		return [];
	}

	public function exposeParse(string $raw): array {
		return $this->parseResponse($raw);
	}
}

class ParseResponseLengthTest extends TestCase {
	private TestableParser $parser;

	protected function setUp(): void {
		$this->parser = new TestableParser();
	}

	public function testAcceptsDescriptionInRange(): void {
		$desc = str_repeat('a', 140);
		$json = json_encode(['meta_description' => $desc, 'keywords' => ['seo', 'test']]);
		$result = $this->parser->exposeParse($json);
		$this->assertSame($desc, $result['meta_description']);
	}

	public function testTruncatesDescriptionOver160(): void {
		$desc = str_repeat('word ', 40); // 200 chars
		$json = json_encode(['meta_description' => $desc, 'keywords' => ['seo']]);
		$result = $this->parser->exposeParse($json);
		$this->assertLessThanOrEqual(160, mb_strlen($result['meta_description']));
	}

	public function testThrowsExceptionWhenUnder80(): void {
		$desc = str_repeat('a', 50);
		$json = json_encode(['meta_description' => $desc, 'keywords' => ['seo']]);
		$this->expectException(MetaDescriptionTooShortException::class);
		$this->parser->exposeParse($json);
	}

	public function testExceptionCarriesData(): void {
		$desc = str_repeat('a', 50);
		$keywords = ['seo', 'test'];
		$json = json_encode(['meta_description' => $desc, 'keywords' => $keywords]);
		try {
			$this->parser->exposeParse($json);
			$this->fail('Expected exception');
		} catch (MetaDescriptionTooShortException $e) {
			$data = $e->getData();
			$this->assertSame($desc, $data['meta_description']);
			$this->assertSame($keywords, $data['keywords']);
		}
	}

	public function testAcceptsSilentlyBetween80And119(): void {
		$desc = str_repeat('a', 100);
		$json = json_encode(['meta_description' => $desc, 'keywords' => ['seo']]);
		$result = $this->parser->exposeParse($json);
		$this->assertSame($desc, $result['meta_description']);
	}
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `cd D:/0-Laragon/www/2026_websites/Meta-Generator && vendor/bin/phpunit tests/MetaGenerator/ParseResponseLengthTest.php`
Expected: FAIL — no length checking in parseResponse yet

- [ ] **Step 3: Add length checks to parseResponse()**

Replace the return block in `parseResponse()` (after the structure validation) with:

```php
		$result = [
			'meta_description' => trim($data['meta_description']),
			'keywords'         => array_values(array_filter(
				array_map('trim', $data['keywords']),
				fn(string $k): bool => $k !== ''
			)),
		];

		$descLen = mb_strlen($result['meta_description']);

		// Too short — signal provider to retry
		if ($descLen < 80) {
			throw new MetaDescriptionTooShortException($result);
		}

		// Too long — smart truncate
		if ($descLen > 160) {
			$result['meta_description'] = $this->truncateDescription($result['meta_description']);
		}

		return $result;
```

- [ ] **Step 4: Run all tests**

Run: `cd D:/0-Laragon/www/2026_websites/Meta-Generator && vendor/bin/phpunit tests/MetaGenerator/`
Expected: All tests PASS (both TruncateDescriptionTest and ParseResponseLengthTest)

- [ ] **Step 5: Commit**

```bash
git add src/MetaGenerator/AbstractMetaGenerator.php tests/MetaGenerator/ParseResponseLengthTest.php
git commit -m "feat: add length validation to parseResponse — truncate or retry"
```

---

## Chunk 3: Provider Retry Logic

### Task 5: Add retry logic to GeminiMetaGenerator

**Files:**
- Modify: `src/MetaGenerator/GeminiMetaGenerator.php:17-51` (the `generate()` method)

- [ ] **Step 1: Extract API call to a private callApi() method**

Move the existing body of `generate()` (the payload building, cURL call, response extraction) into a new private method. Keep `post()` unchanged.

```php
	private function callApi(string $prompt): array {
		$url = self::API_BASE . urlencode($this->model) . ':generateContent?key=' . urlencode($this->apiKey);

		$payload = json_encode([
			'contents'         => [
				[
					'parts' => [
						['text' => $prompt],
					],
				],
			],
			'generationConfig' => [
				'responseMimeType' => 'application/json',
				'temperature'      => 0.4,
			],
		]);

		[$body, $httpCode] = $this->post($url, $payload, [
			'Content-Type: application/json',
		]);

		if ($httpCode !== 200) {
			$error = json_decode($body, true)['error']['message'] ?? "HTTP {$httpCode}";
			throw new \RuntimeException("Gemini API error: {$error}");
		}

		$decoded = json_decode($body, true);
		$text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';

		if ($text === '') {
			throw new \RuntimeException('Gemini returned an empty response');
		}

		return $this->parseResponse($text);
	}
```

- [ ] **Step 2: Replace generate() with retry logic**

Now replace the `generate()` method to use `callApi()`:

```php
	public function generate(string $blurb): array {
		$prompt = $this->buildPrompt($blurb);

		try {
			return $this->callApi($prompt);
		} catch (MetaDescriptionTooShortException $e) {
			// Retry once with a stricter prompt
			try {
				return $this->callApi(
					$prompt . "\n\nIMPORTANT: The meta description must be at least 120 characters. Expand it with more detail."
				);
			} catch (MetaDescriptionTooShortException $e2) {
				// Accept the short result rather than looping
				return $e2->getData();
			}
		}
	}
```

- [ ] **Step 3: Verify syntax**

Run: `cd D:/0-Laragon/www/2026_websites/Meta-Generator && php -l src/MetaGenerator/GeminiMetaGenerator.php`
Expected: `No syntax errors detected`

- [ ] **Step 4: Commit**

```bash
git add src/MetaGenerator/GeminiMetaGenerator.php
git commit -m "feat: add retry logic for too-short descriptions in Gemini provider"
```

---

### Task 6: Add retry logic to ClaudeMetaGenerator

**Files:**
- Modify: `src/MetaGenerator/ClaudeMetaGenerator.php:18-51` (the `generate()` method)

- [ ] **Step 1: Extract API call to a private callApi() method**

Move the existing body of `generate()` into a new private method. Keep `post()` unchanged.

```php
	private function callApi(string $prompt): array {
		$payload = json_encode([
			'model'      => $this->model,
			'max_tokens' => 512,
			'messages'   => [
				[
					'role'    => 'user',
					'content' => $prompt,
				],
			],
		]);

		$headers = [
			'Content-Type: application/json',
			'x-api-key: ' . $this->apiKey,
			'anthropic-version: ' . self::API_VERSION,
		];

		[$body, $httpCode] = $this->post($payload, $headers);

		if ($httpCode !== 200) {
			$error = json_decode($body, true)['error']['message'] ?? "HTTP {$httpCode}";
			throw new \RuntimeException("Claude API error: {$error}");
		}

		$decoded = json_decode($body, true);
		$text = $decoded['content'][0]['text'] ?? '';

		if ($text === '') {
			throw new \RuntimeException('Claude returned an empty response');
		}

		return $this->parseResponse($text);
	}
```

- [ ] **Step 2: Replace generate() with retry logic**

Now replace the `generate()` method to use `callApi()`:

```php
	public function generate(string $blurb): array {
		$prompt = $this->buildPrompt($blurb);

		try {
			return $this->callApi($prompt);
		} catch (MetaDescriptionTooShortException $e) {
			// Retry once with a stricter prompt
			try {
				return $this->callApi(
					$prompt . "\n\nIMPORTANT: The meta description must be at least 120 characters. Expand it with more detail."
				);
			} catch (MetaDescriptionTooShortException $e2) {
				// Accept the short result rather than looping
				return $e2->getData();
			}
		}
	}
```

- [ ] **Step 3: Verify syntax**

Run: `cd D:/0-Laragon/www/2026_websites/Meta-Generator && php -l src/MetaGenerator/ClaudeMetaGenerator.php`
Expected: `No syntax errors detected`

- [ ] **Step 4: Commit**

```bash
git add src/MetaGenerator/ClaudeMetaGenerator.php
git commit -m "feat: add retry logic for too-short descriptions in Claude provider"
```

---

### Task 7: Final verification

- [ ] **Step 1: Run full test suite**

Run: `cd D:/0-Laragon/www/2026_websites/Meta-Generator && vendor/bin/phpunit tests/MetaGenerator/`
Expected: All tests PASS

- [ ] **Step 2: Syntax check all modified files**

Run: `cd D:/0-Laragon/www/2026_websites/Meta-Generator && php -l src/MetaGenerator/AbstractMetaGenerator.php && php -l src/MetaGenerator/GeminiMetaGenerator.php && php -l src/MetaGenerator/ClaudeMetaGenerator.php && php -l src/MetaGenerator/MetaDescriptionTooShortException.php`
Expected: `No syntax errors detected` for all four files

- [ ] **Step 3: Manual smoke test (optional)**

Open `index.html` in browser, submit a blurb, verify the returned meta description is ≤160 chars.
