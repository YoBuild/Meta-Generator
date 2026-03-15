<?php
// src/MetaGenerator/GeminiMetaGenerator.php

declare(strict_types=1);

namespace MetaGenerator;

class GeminiMetaGenerator extends AbstractMetaGenerator
{
	private const API_BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';

	public function __construct(
		private readonly string $apiKey,
		private readonly string $model = 'gemini-2.0-flash',
	) {}

	public function generate(string $blurb): array
	{
		$url = self::API_BASE . urlencode($this->model) . ':generateContent?key=' . urlencode($this->apiKey);

		$payload = json_encode([
			'contents'         => [
				[
					'parts' => [
						['text' => $this->buildPrompt($blurb)],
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
		$text    = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';

		if ($text === '') {
			throw new \RuntimeException('Gemini returned an empty response');
		}

		return $this->parseResponse($text);
	}

	/**
	 * @return array{0: string, 1: int}
	 */
	private function post(string $url, string $payload, array $headers): array
	{
		$ch = curl_init($url);

		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $payload,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_TIMEOUT        => 30,
		]);

		$body     = (string) curl_exec($ch);
		$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$curlErr  = curl_error($ch);

		curl_close($ch);

		if ($curlErr !== '') {
			throw new \RuntimeException("cURL error (Gemini): {$curlErr}");
		}

		return [$body, $httpCode];
	}
}
