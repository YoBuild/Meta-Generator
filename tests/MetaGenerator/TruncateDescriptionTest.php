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
