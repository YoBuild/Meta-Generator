<?php
// src/MetaGenerator/ClaudeMetaGenerator.php

declare(strict_types=1);

namespace Yohns\MetaGen;

class ClaudeMetaGenerator extends AbstractMetaGenerator {
	private const API_URL = 'https://api.anthropic.com/v1/messages';
	private const API_VERSION = '2023-06-01';

	public function __construct(
		private readonly string $apiKey,
		private readonly string $model = 'claude-haiku-4-5-20251001',
	) {
	}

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

	/**
	 * @return array{0: string, 1: int}
	 */
	private function post(string $payload, array $headers): array {
		$ch = curl_init(self::API_URL);

		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $payload,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_TIMEOUT        => 30,
		]);

		$body = (string) curl_exec($ch);
		$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$curlErr = curl_error($ch);

		curl_close($ch);

		if ($curlErr !== '') {
			throw new \RuntimeException("cURL error (Claude): {$curlErr}");
		}

		return [$body, $httpCode];
	}
}
