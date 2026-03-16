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
