<?php
// src/MetaGenerator/RateLimiter.php

declare(strict_types=1);

namespace Yohns\MetaGen;

class RateLimiter {
	private string $storagePath;
	private int $rpm;
	private int $rpd;

	public function __construct(string $storagePath, int $rpm = 5, int $rpd = 20) {
		$this->storagePath = $storagePath;
		$this->rpm = $rpm;
		$this->rpd = $rpd;
	}

	/**
	 * Check if the given IP is allowed to make a request.
	 * If allowed, records the request and returns true.
	 *
	 * @throws \RuntimeException When rate limit is exceeded (includes retry-after context)
	 */
	public function check(string $ip): void {
		$data = $this->load();
		$now = time();
		$oneMinuteAgo = $now - 60;
		$startOfDay = strtotime('today midnight');

		// Prune entries older than today for this IP
		$entries = $data[$ip] ?? [];
		$entries = array_values(array_filter($entries, fn(int $ts) => $ts >= $startOfDay));

		// Count requests in current windows
		$minuteCount = count(array_filter($entries, fn(int $ts) => $ts >= $oneMinuteAgo));
		$dayCount = count($entries);

		if ($minuteCount >= $this->rpm) {
			throw new RateLimitException(
				"Rate limit exceeded: {$this->rpm} requests per minute. Try again shortly."
			);
		}

		if ($dayCount >= $this->rpd) {
			throw new RateLimitException(
				"Rate limit exceeded: {$this->rpd} requests per day. Try again tomorrow."
			);
		}

		// Record this request
		$entries[] = $now;
		$data[$ip] = $entries;
		$this->save($data);
	}

	private function load(): array {
		if (!file_exists($this->storagePath)) {
			return [];
		}
		$json = file_get_contents($this->storagePath);
		if ($json === false) {
			return [];
		}
		return json_decode($json, true) ?: [];
	}

	private function save(array $data): void {
		$dir = dirname($this->storagePath);
		if (!is_dir($dir)) {
			mkdir($dir, 0755, true);
		}
		file_put_contents($this->storagePath, json_encode($data), LOCK_EX);
	}
}
