<?php
// src/MetaGenerator/AbstractMetaGenerator.php

declare(strict_types=1);

namespace MetaGenerator;

abstract class AbstractMetaGenerator implements MetaGeneratorInterface
{
	/**
	 * Build the prompt sent to whichever AI provider is active.
	 */
	protected function buildPrompt(string $blurb): string
	{
		return <<<PROMPT
		You are an SEO expert. Based on the content blurb below, generate:
		1. A meta description (maximum 160 characters, compelling, naturally includes the primary keyword)
		2. A list of 5 to 8 SEO keywords relevant to the content

		Rules:
		- Respond ONLY with valid JSON. No markdown, no code fences, no extra text.
		- Use this exact structure: {"meta_description": "...", "keywords": ["kw1", "kw2", ...]}
		- meta_description must be 120–160 characters
		- keywords must be lowercase, single words or short phrases

		Content blurb:
		{$blurb}
		PROMPT;
	}

	/**
	 * Parse and validate the JSON string returned by the AI.
	 *
	 * @return array{meta_description: string, keywords: string[]}
	 * @throws \RuntimeException
	 */
	protected function parseResponse(string $raw): array
	{
		// Strip any accidental markdown code fences
		$json = preg_replace('/```(?:json)?\s*|\s*```/', '', trim($raw));

		$data = json_decode($json, true);

		if (
			!is_array($data)
			|| !isset($data['meta_description'], $data['keywords'])
			|| !is_string($data['meta_description'])
			|| !is_array($data['keywords'])
		) {
			throw new \RuntimeException('Unexpected AI response structure: ' . $raw);
		}

		return [
			'meta_description' => trim($data['meta_description']),
			'keywords'         => array_values(array_filter(
				array_map('trim', $data['keywords']),
				fn(string $k): bool => $k !== ''
			)),
		];
	}
}
