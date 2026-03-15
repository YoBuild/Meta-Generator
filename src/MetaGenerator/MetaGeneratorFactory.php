<?php
// src/MetaGenerator/MetaGeneratorFactory.php

declare(strict_types=1);

namespace MetaGenerator;

class MetaGeneratorFactory
{
	/**
	 * Instantiate the correct generator based on config['provider'].
	 *
	 * @param  array{provider: string, gemini: array, claude: array} $config
	 * @throws \InvalidArgumentException
	 */
	public static function make(array $config): MetaGeneratorInterface
	{
		$provider = $config['provider'] ?? '';

		return match ($provider) {
			'gemini' => new GeminiMetaGenerator(
				apiKey: $config['gemini']['api_key'],
				model:  $config['gemini']['model'] ?? 'gemini-2.0-flash',
			),
			'claude' => new ClaudeMetaGenerator(
				apiKey: $config['claude']['api_key'],
				model:  $config['claude']['model'] ?? 'claude-haiku-4-5-20251001',
			),
			default => throw new \InvalidArgumentException(
				"Unknown AI provider: \"{$provider}\". Expected 'gemini' or 'claude'."
			),
		};
	}
}
