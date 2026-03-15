# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

AI-powered meta description and keyword generator. Single-page web app that sends a content blurb to an AI provider (Gemini or Claude) and returns an SEO-optimized meta description (120-160 chars) and 5-8 keywords.

## Setup

```bash
composer install
cp config/ai.example.php config/ai.php   # then add your API key(s)
```

## Architecture

**Flow:** `index.html` → `js/MetaGenerator.js` → `POST /api/generate-meta.php` → `MetaGeneratorFactory::make()` → `{Gemini|Claude}MetaGenerator::generate()` → AI API → JSON response

**Strategy pattern:** `MetaGeneratorInterface` → `AbstractMetaGenerator` (prompt building + response parsing) → concrete implementations (`GeminiMetaGenerator`, `ClaudeMetaGenerator`). Factory selects provider from config.

**Namespace:** `Yohns\MetaGen\` maps to `src/MetaGenerator/` via PSR-4 — note the directory name differs from the namespace.

## Configuration

- `config/ai.php` — active config (gitignored), sets provider and API keys
- `config/ai.example.php` — template with placeholder keys
- Provider switching: change `'provider'` key to `'gemini'` or `'claude'`
- Rate limiting: per-IP, configurable `rpm` (default 5) and `rpd` (default 20) in `rate_limit` block
- `rate_limit.storage_path` — developer sets the JSON file path; defaults to `storage/rate_limit.json`
- `storage/` is gitignored and auto-created on first request

## Code Style

- **K&R braces** — opening brace on same line
- **Tabs** for indentation (enforced by `.editorconfig`)
- **LF** line endings
- PHP requires `^8.2`

## Key Constraints

- Blurb input max: 2000 characters (validated both client and server side)
- AI response must contain `meta_description` (string, 120-160 chars) and `keywords` (array, 5-8 items)
- cURL timeout: 30 seconds for AI API calls
- Frontend is vanilla JS (no framework), Bootstrap 5.3.8 dark theme

## Adding a New AI Provider

1. Create `src/MetaGenerator/{Name}MetaGenerator.php` extending `AbstractMetaGenerator`
2. Implement `generate(string $blurb): array` with API-specific cURL logic
3. Add case to `MetaGeneratorFactory::make()`
4. Add API key and optional model to `config/ai.php` and `config/ai.example.php`
