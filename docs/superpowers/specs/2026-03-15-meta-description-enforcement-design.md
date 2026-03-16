# Meta Description Length Enforcement & Prompt Improvements

**Date:** 2026-03-15
**Status:** Approved

## Problem

AI providers (Gemini and Claude) frequently return meta descriptions exceeding the 160-character limit. The current system relies solely on prompt instructions with no server-side enforcement. Additionally, the prompt lacks quality-focused rules.

## Solution

### 1. Prompt Improvements

Update only the `Rules:` block in `AbstractMetaGenerator::buildPrompt()`. The preamble ("You are an SEO expert...") and numbered instructions stay unchanged. The new rules block:

```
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
```

### 2. Smart Truncation in `parseResponse()`

After parsing JSON, check meta description length using `mb_strlen()` (AI responses may contain multibyte characters):

- **Over 160 chars:** Smart truncate via `truncateDescription()`.
- **Under 80 chars:** Throw `MetaDescriptionTooShortException` (carries the parsed data including keywords).
- **80–119 chars:** Accept silently — not ideal but not worth an API call. No warning field in the response.
- **120–160 chars:** Pass through unchanged.

#### `truncateDescription()` algorithm

Method signature: `protected function truncateDescription(string $desc): string` (protected to match `buildPrompt()`/`parseResponse()` visibility).

1. Find the last sentence boundary (`.` `?` `!`) where the substring length (including the boundary character) is between 120–160 chars.
2. If found, truncate there.
3. If no sentence boundary in range, find the last word boundary (space) at or before position 160.
4. If no word boundary found (e.g., single very long word), hard `mb_substr()` at 160 as final fallback.
5. Trim trailing whitespace from the result.

### 3. Retry Logic in Providers

Both `GeminiMetaGenerator::generate()` and `ClaudeMetaGenerator::generate()` follow this pattern:

1. Call the AI via `buildPrompt($blurb)`, parse response via `parseResponse()`
2. If `MetaDescriptionTooShortException` is caught:
   - Retry **once** by concatenating the hint to the output of `buildPrompt($blurb)`: `"\n\nIMPORTANT: The meta description must be at least 120 characters. Expand it with more detail."`
   - This means both providers use a single-message approach (concatenated prompt text), keeping things simple for both Gemini's single-turn and Claude's messages format
3. Retry response runs through `parseResponse()` (truncation applies if it overshoots)
4. If retry also throws `MetaDescriptionTooShortException`, retrieve the short result from the exception and return it rather than looping
5. The retry fully replaces the first attempt (both description and keywords) — no cherry-picking across attempts

Worst case: 2 API calls. The user always gets a result.

### 4. New Exception Class

`src/MetaGenerator/MetaDescriptionTooShortException.php` — extends `\RuntimeException`. Carries the parsed data array so the provider can extract and return it on a second failure. Follows the same pattern as existing `RateLimitException`.

```php
class MetaDescriptionTooShortException extends \RuntimeException {
	public function __construct(
		private readonly array $data,
		string $message = 'Meta description too short',
	) {
		parent::__construct($message);
	}

	public function getData(): array {
		return $this->data;
	}
}
```

### 5. No Frontend Changes

The frontend already displays a char count indicator with green/red coloring at the 160-char threshold. Since truncation and retries happen server-side, no JS changes are needed.

## Files Modified

- `src/MetaGenerator/AbstractMetaGenerator.php` — updated prompt rules, added `truncateDescription()`, added length checks in `parseResponse()`
- `src/MetaGenerator/GeminiMetaGenerator.php` — retry logic in `generate()`
- `src/MetaGenerator/ClaudeMetaGenerator.php` — retry logic in `generate()`
- `src/MetaGenerator/MetaDescriptionTooShortException.php` — new file

## Architecture

Approach B (validation in `parseResponse()`, retry in providers) was chosen because:

- `parseResponse()` stays focused on validation
- Providers own their API calls (existing pattern)
- Minimal duplication (try/catch + one retry per provider)
- No new classes beyond the exception

## Testing Notes

The `truncateDescription()` method has multiple boundary conditions that should be tested:

- Exactly 120, exactly 160 chars (pass through)
- Sentence boundary truncation within 120-160 range
- Word boundary fallback when no sentence boundary in range
- Hard `mb_substr()` fallback for no-space strings
- Multibyte character handling
- Retry flow: short → retry → success / short → retry → still short → accept
