<?php
// src/MetaGenerator/MetaGeneratorInterface.php

declare(strict_types=1);

namespace Yohns\MetaGen;

interface MetaGeneratorInterface {
	/**
	 * Generate meta description and keywords from a content blurb.
	 *
	 * @param  string $blurb  Raw content blurb from the user
	 * @return array{meta_description: string, keywords: string[]}
	 */
	public function generate(string $blurb): array;
}
