<?php
// src/MetaGenerator/AbstractMetaGenerator.php

declare(strict_types=1);

namespace Yohns\MetaGen;

abstract class AbstractMetaGenerator implements MetaGeneratorInterface {
	/**
	 * Call the AI API with the given prompt and return parsed results.
	 */
	abstract protected function callApi(string $prompt): array;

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

	/**
	 * Build the prompt sent to whichever AI provider is active.
	 */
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

	/**
	 * Parse and validate the JSON string returned by the AI.
	 *
	 * @return array{meta_description: string, keywords: string[]}
	 * @throws \RuntimeException
	 */
	protected function parseResponse(string $raw): array {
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
	}
}
