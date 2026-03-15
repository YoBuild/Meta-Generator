# Meta Description Length Enforcement & Prompt Improvements

**Date:** 2026-03-15
**Status:** Approved

## Problem

AI providers (Gemini and Claude) frequently return meta descriptions exceeding the 160-character limit. The current system relies solely on prompt instructions with no server-side enforcement. Additionally, the prompt lacks quality-focused rules.

## Solution

### 1. Prompt Improvements

Update `AbstractMetaGenerator::buildPrompt()` with expanded rules:

```
Rules:
- Respond ONLY with valid JSON. No markdown, no code fences, no extra text.
- Use this exact structure: {"meta_description": "...", "keywords": ["kw1", "kw2", ...]}
- meta_description must be 120–160 characters
- keywords must be lowercase, single words or short phrases
- Responses must be brief and concise
- Count characters carefully. If over 160, rewrite shorter.
- Do NOT include the brand/site name in the meta description
- Start with an action verb or compelling hook, not "This page..."
- Do not use filler phrases like "Discover", "Learn more about", "Welcome to"
- Do not repeat the same keyword in both the description and the keywords list
```

### 2. Smart Truncation in `parseResponse()`

After parsing JSON, check meta description length:

- **Over 160 chars:** Smart truncate via new private method `truncateDescription()`. Try to cut at the last sentence boundary (`.` `?` `!`) that keeps length within 120–160 chars. If no sentence boundary exists above 120, fall back to the last word boundary before 160 chars.
- **Under 80 chars:** Throw `MetaDescriptionTooShortException` so the provider can retry.
- **80–119 chars:** Accept as-is (not ideal but not worth an API call).
- **120–160 chars:** Pass through unchanged.

### 3. Retry Logic in Providers

Both `GeminiMetaGenerator::generate()` and `ClaudeMetaGenerator::generate()` follow this pattern:

1. Call the AI, parse response via `parseResponse()`
2. If `MetaDescriptionTooShortException` is caught, retry **once** with an appended prompt hint: `"The meta description must be at least 120 characters. Expand it with more detail."`
3. Retry response still runs through `parseResponse()` (truncation applies if it overshoots)
4. If retry also throws `MetaDescriptionTooShortException`, accept the short description rather than looping

Worst case: 2 API calls. The user always gets a result.

### 4. New Exception Class

`src/MetaGenerator/MetaDescriptionTooShortException.php` — extends `\RuntimeException`. Follows the same pattern as existing `RateLimitException`. Named exception for control flow, no extra logic.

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
