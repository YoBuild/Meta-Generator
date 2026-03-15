<?php
// config/ai.php

/**
 * AI Provider Configuration
 *
 * Set 'provider' to 'gemini' or 'claude' to switch between APIs.
 */

return [

	'provider' => 'gemini', // 'gemini' | 'claude'

	// Get your Gemini API key at: https://aistudio.google.com/apikey
	'gemini' => [
		'api_key' => 'YOUR_GEMINI_API_KEY',
		'model'   => 'gemini-2.0-flash',
	],

	// Get your Claude API key at: https://console.anthropic.com/settings/keys
	'claude' => [
		'api_key' => 'YOUR_CLAUDE_API_KEY',
		'model'   => 'claude-haiku-4-5-20251001',
	],

	// Rate limiting (per IP)
	'rate_limit' => [
		'enabled'      => true,
		'rpm'          => 5,   // Requests Per Minute
		'rpd'          => 20,  // Requests Per Day
		'storage_path' => __DIR__ . '/../storage/rate_limit.json',
	],

];
